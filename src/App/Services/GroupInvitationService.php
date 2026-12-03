<?php

declare(strict_types=1);

namespace App\Services;

use App\Events\GroupInvitationCreated;
use App\Exceptions\InvitationException as E;
use App\Models\Audience;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupInvitationEmail;
use App\Models\GroupInvitationUse;
use App\Models\GroupJoinRequest;
use App\Models\GroupUser;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Core\Events\EventDispatcher;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\GateException;
use Core\Security\Hasher;
use Core\Support\Str;
use Throwable;

/**
 * Invitations (liens à durée limitée) et demandes d'adhésion à un groupe.
 *
 * Règles :
 *  - un lien a un TTL, un nombre max d'utilisations (NULL = illimité) et une liste
 *    blanche d'e-mails optionnelle ;
 *  - un lien de compte existant donne le rôle de groupe « member » ;
 *  - un lien de création de compte est limité et n'accorde qu'un rôle global inférieur à
 *    celui de son créateur ; le rôle de groupe reste « member » ;
 *  - une demande d'adhésion notifie les admins du groupe, ou le propriétaire s'il n'y en a pas.
 */
final class GroupInvitationService
{
    public const PERM_INVITE = 'group.invite';
    public const PERM_REVIEW = 'group.setMember';

    public const DEFAULT_TTL_MINUTES = 10080;   // 7 jours
    public const MIN_TTL_MINUTES = 5;
    public const MAX_TTL_MINUTES = 43200;       // 30 jours
    public const MAX_USES_CAP = 1000;
    public const MAX_EMAILS = 50;
    public const MAX_ACTIVE_PER_GROUP = 20;

    public const MAX_PENDING_REQUESTS_PER_USER = 5;
    public const REQUEST_COOLDOWN_HOURS = 0;   // délai avant de redemander après un refus
    public const REQUEST_TTL_DAYS = 30;
    public const MESSAGE_MAX = 500;

    public const JOIN_PATH = '/groups/join/';                 // + jeton
    public const REGISTRATION_PATH = '/group-invitation/';    // + jeton
    public const REQUESTS_URL = '/dashboard/groups'; // où l'admin traite les demandes
    public const MY_GROUPS_URL = '/dashboard/account/groups';

    public function __construct(
        private readonly EventDispatcher $events,
        private readonly Hasher $hasher,
    ) {}

    // ============================================
    // DROITS
    // ============================================

    public function canInvite(User $user, Group $group): bool
    {
        return $user->isSuper() || ($group->isAdmin($user) && $user->hasPermission(self::PERM_INVITE));
    }

    public function canReview(User $user, Group $group): bool
    {
        return $user->isSuper() || ($group->isAdmin($user) && $user->hasPermission(self::PERM_REVIEW));
    }

    // ============================================
    // INVITATIONS
    // ============================================

    /**
     * @param array{ttl_minutes?: int|string, max_uses?: int|string|null, emails?: array<mixed>, label?: string|null, account_type?: string, registration_role?: string|null} $options
     * @return array{invitation: GroupInvitation, token: string, path: string}
     */
    public function createInvitation(Group $group, User $actor, array $options = []): array
    {
        if (!$this->canInvite($actor, $group)) {
            throw new GateException('Vous n’avez pas le droit d’inviter dans ce groupe.');
        }

        $ttl = (int) ($options['ttl_minutes'] ?? self::DEFAULT_TTL_MINUTES);
        if ($ttl < self::MIN_TTL_MINUTES || $ttl > self::MAX_TTL_MINUTES) {
            throw new E('La durée de validité doit être comprise entre 5 minutes et 30 jours.', E::LIMIT);
        }

        $maxUses = $options['max_uses'] ?? null;
        $maxUses = ($maxUses === null || $maxUses === '') ? null : (int) $maxUses;
        if ($maxUses !== null && ($maxUses < 1 || $maxUses > self::MAX_USES_CAP)) {
            throw new E('Le nombre d’utilisations doit être compris entre 1 et ' . self::MAX_USES_CAP . '.', E::LIMIT);
        }

        $registrationRole = null;
        if (($options['account_type'] ?? 'existing') === 'create_account') {
            $memberRole = Role::findBySlug(User::MEMBER_SLUG);
            if ($memberRole === null || $memberRole->getLevel() >= User::MODERATOR_LEVEL) {
                throw new E('Le rôle membre n’est pas disponible.', E::NOT_ALLOWED);
            }
            $registrationRole = User::MEMBER_SLUG;

            $activeGroupId = GroupInvitation::activeRegistrationGroupId();
            if ($activeGroupId !== null && $activeGroupId !== $groupId) {
                throw new E('L’inscription est déjà réservée à un autre groupe. Révoquez son lien pour changer de groupe.', E::NOT_ALLOWED);
            }
            if ($maxUses === null) {
                throw new E('Une invitation de création de compte doit avoir un nombre maximal d’utilisations.', E::LIMIT);
            }
        } elseif (($options['account_type'] ?? 'existing') !== 'existing') {
            throw new E('Le type d’invitation choisi est invalide.', E::INVALID);
        }

        $emails = $this->normalizeEmails($options['emails'] ?? []);
        if ($registrationRole !== null && $emails !== []) {
            throw new E('La restriction par adresse e-mail est réservée aux invitations de comptes existants.', E::NOT_ALLOWED);
        }
        // Liste blanche : chaque adresse ne peut servir qu'une fois => plafond naturel.
        if ($emails !== [] && ($maxUses === null || $maxUses > count($emails))) {
            $maxUses = count($emails);
        }

        $label = trim(strip_tags((string) ($options['label'] ?? '')));
        $label = $label === '' ? null : mb_substr($label, 0, 100);

        $groupId = (int) $group->getKey();
        if (GroupInvitation::countActiveForGroup($groupId) >= self::MAX_ACTIVE_PER_GROUP) {
            throw new E('Trop d’invitations actives pour ce groupe. Révoquez-en avant d’en créer une nouvelle.', E::LIMIT);
        }

        $token = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $invitation = null;

        GroupInvitation::table()->transactionOrThrow(function () use (&$invitation, $groupId, $actor, $token, $label, $maxUses, $ttl, $emails, $now, $registrationRole): void {
            $invitation = GroupInvitation::create([
                'group_id' => $groupId,
                'created_by' => (int) $actor->getKey(),
                'token_hash' => GroupInvitation::hashToken($token),
                'label' => $label,
                'status' => GroupInvitation::STATUS_ACTIVE,
                'max_uses' => $maxUses,
                'registration_role' => $registrationRole,
                'uses_count' => 0,
                'expires_at' => date('Y-m-d H:i:s', time() + $ttl * 60),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($emails as $email) {
                GroupInvitationEmail::create([
                    'invitation_id' => (int) $invitation->getKey(),
                    'email' => $email,
                    'user_id' => User::findByMail($email)?->getKey(),
                    'created_at' => $now,
                ]);
            }
        });
        if (!$invitation || !$invitation instanceof GroupInvitation)
            throw new FailedProcessingException();
        $this->events->dispatch(new GroupInvitationCreated($invitation, $token, $emails, (int) $actor->getKey()));

        $path = $registrationRole === null
            ? self::JOIN_PATH . $token
            : self::REGISTRATION_PATH . $token;

        return ['invitation' => $invitation, 'token' => $token, 'path' => $path];
    }

    public function revokeInvitation(GroupInvitation $invitation, User $actor): bool
    {
        $group = $invitation->group();
        if ($group === null || !$this->canInvite($actor, $group)) {
            throw new GateException('Vous n’avez pas le droit de révoquer cette invitation.');
        }
        if ((string) $invitation->getAttribute('status') === GroupInvitation::STATUS_REVOKED) {
            return true;
        }

        $now = date('Y-m-d H:i:s');

        return $invitation->update([
            'status' => GroupInvitation::STATUS_REVOKED,
            'revoked_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Aperçu public d'un lien (page « Vous êtes invité à rejoindre … »), sans consommer d'utilisation.
     *
     * @return array<string, mixed>
     */
    public function preview(string $token, ?User $viewer = null): array
    {
        $invitation = $this->resolveUsable($token);
        $group = $invitation->group() ?? throw new E('Invitation invalide.', E::INVALID);

        return [
            'group' => [
                'name' => $group->getName(),
                'description' => (string) ($group->getAttribute('description') ?? ''),
                'image' => $group->imageUrl(),
                'members_count' => $group->membersCount(),
            ],
            'expires_at' => (string) $invitation->getAttribute('expires_at'),
            'remaining_uses' => $invitation->remainingUses(),
            'restricted' => $invitation->isRestricted(),
            'already_member' => $viewer !== null && $group->hasMember($viewer),
            'creates_account' => $invitation->createsAccounts(),
            'registration_role' => $invitation->registrationRole(),
        ];
    }

    /**
     * Crée un compte depuis l’inscription publique et l’ajoute comme membre
     * au seul groupe configuré par le super-administrateur.
     *
     * @param array{name: string, email: string, password: string} $data
     */
    public function registerPublicAccount(Group $group, array $data): User
    {
        $email = mb_strtolower(trim($data['email']));
        if (User::alreadyExists($email, 'email')) {
            throw new E('Cette adresse e-mail est déjà utilisée.', E::ALREADY_USED);
        }

        $role = Role::findBySlug(User::MEMBER_SLUG);
        if ($role === null || $role->getLevel() >= User::MODERATOR_LEVEL) {
            throw new E('Le rôle membre n’est pas disponible.', E::NOT_ALLOWED);
        }

        $name = trim($data['name']);
        $username = strtolower(Str::removeAccents(Str::toSeparator($name)));
        while (User::alreadyExists($username, 'username')) {
            $username = strtolower(User::MEMBER_SLUG . '_' . $username . '_' . Str::random(rand(1, 5)));
        }

        $user = null;
        GroupInvitation::table()->transactionOrThrow(function () use (&$user, $group, $role, $name, $email, $username, $data): void {
            if (User::alreadyExists($email, 'email')) {
                throw new E('Cette adresse e-mail est déjà utilisée.', E::ALREADY_USED);
            }

            $user = User::make([
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'password' => $this->hasher->hash($data['password']),
            ]);
            if (!$user->save() || !$role->assignTo((int) $user->getKey())) {
                throw new FailedProcessingException('Impossible de créer le compte ou de lui attribuer son rôle.');
            }

            $group->addMember($user, GroupUser::ROLE_MEMBER);
            $this->events->dispatch(new \App\Events\UserCreated($user));
        });

        if (!$user instanceof User) {
            throw new FailedProcessingException('Impossible de créer le compte.');
        }

        return $user;
    }

    /**
     * Creates an account with the fixed role on a registration invitation and
     * consumes that invitation in the same transaction.
     *
     * @param array{name: string, email: string, password: string} $data
     */
    public function registerAccount(string $token, array $data): User
    {
        $invitation = $this->resolveUsable($token);
        $roleSlug = $invitation->registrationRole();
        if ($roleSlug === null) {
            throw new E('Cette invitation est réservée aux comptes existants.', E::INVALID);
        }

        $group = $invitation->group() ?? throw new E('Invitation invalide.', E::INVALID);
        $email = mb_strtolower(trim($data['email']));
        if ($invitation->isRestricted() && !$invitation->allowsEmail($email)) {
            throw new E('Cette invitation ne vous est pas destinée.', E::NOT_ALLOWED);
        }

        if (User::alreadyExists($email, 'email')) {
            throw new E('Cette adresse e-mail est déjà utilisée.', E::ALREADY_USED);
        }

        $role = Role::findBySlug($roleSlug);
        if ($role === null) {
            throw new E('Le rôle configuré pour cette invitation n’existe plus.', E::INVALID);
        }
        if ($roleSlug !== User::MEMBER_SLUG || $role->getLevel() >= User::MODERATOR_LEVEL) {
            throw new E('Cette invitation ne peut créer qu’un compte membre sans droits administrateur.', E::NOT_ALLOWED);
        }

        $name = trim($data['name']);
        $username = strtolower(Str::removeAccents(Str::toSeparator($name)));
        while (User::alreadyExists($username, 'username')) {
            $username = strtolower($roleSlug . '_' . $username . '_' . Str::random(rand(1, 5)));
        }

        $user = null;
        $now = date('Y-m-d H:i:s');
        $invitationId = (int) $invitation->getKey();
        GroupInvitation::table()->transactionOrThrow(function () use (
            &$user,
            $invitation,
            $invitationId,
            $group,
            $role,
            $name,
            $email,
            $username,
            $data,
            $now
        ): void {
            if (User::alreadyExists($email, 'email')) {
                throw new E('Cette adresse e-mail est déjà utilisée.', E::ALREADY_USED);
            }

            $user = User::make([
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'password' => $this->hasher->hash($data['password']),
            ]);
            if (!$user->save() || !$role->assignTo($user->getKey())) {
                throw new FailedProcessingException('Impossible de créer le compte ou de lui attribuer son rôle.');
            }

            $userId = (int) $user->getKey();
            $this->claimUse($invitation);
            GroupInvitationUse::create([
                'invitation_id' => $invitationId,
                'user_id' => $userId,
                'used_at' => $now,
            ]);
            GroupInvitationEmail::table()
                ->where('invitation_id', '=', $invitationId)
                ->where('email', '=', $email)
                ->update(['user_id' => $userId, 'used_at' => $now]);
            $group->addMember($user, GroupUser::ROLE_MEMBER);

            $this->events->dispatch(new \App\Events\UserCreated($user));
        });

        if (!$user instanceof User) {
            throw new FailedProcessingException('Impossible de créer le compte.');
        }

        GroupInvitation::find($invitationId)?->refreshStatus();

        return $user;
    }

    /**
     * Utilise un lien d'invitation : le consomme et ajoute l'utilisateur comme membre.
     */
    public function accept(string $token, User $user): ?GroupUser
    {
        $invitation = $this->resolveUsable($token);
        if ($invitation->createsAccounts()) {
            throw new E('Cette invitation doit être utilisée pour créer un compte.', E::NOT_ALLOWED);
        }
        $group = $invitation->group() ?? throw new E('Invitation invalide.', E::INVALID);
        $invitationId = (int) $invitation->getKey();
        $userId = (int) $user->getKey();

        if (!$user->is_active()) {
            throw new E('Un compte inactif ne peut pas rejoindre un groupe.', E::INACTIVE_ACCOUNT);
        }
        if ($group->hasMember($user)) {
            throw new E('Vous êtes déjà membre de ce groupe.', E::ALREADY_MEMBER);
        }
        if ($invitation->isRestricted() && (!$user->isEmailVerified() || !$invitation->allowsEmail($user->getEmail()))) {
            // Message volontairement neutre : ne pas révéler la liste des adresses.
            throw new E('Cette invitation ne vous est pas destinée.', E::NOT_ALLOWED);
        }
        if (GroupInvitationUse::hasUsed($invitationId, $userId)) {
            throw new E('Vous avez déjà utilisé cette invitation.', E::ALREADY_USED);
        }

        $membership = null;
        $now = date('Y-m-d H:i:s');

        GroupInvitation::table()->transactionOrThrow(function () use (&$membership, $invitation, $invitationId, $group, $user, $userId, $now): void {
            $this->claimUse($invitation);

            GroupInvitationUse::create(['invitation_id' => $invitationId, 'user_id' => $userId, 'used_at' => $now]);

            GroupInvitationEmail::table()
                ->where('invitation_id', '=', $invitationId)
                ->where('email', '=', mb_strtolower($user->getEmail()))
                ->update(['user_id' => $userId, 'used_at' => $now]);

            $membership = $group->addMember($user, GroupUser::ROLE_MEMBER);

            // Une éventuelle demande en attente devient sans objet.
            $pending = GroupJoinRequest::findPending((int) $group->getKey(), $userId);
            $pending?->update([
                'status' => GroupJoinRequest::STATUS_APPROVED,
                'reviewed_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $fresh = GroupInvitation::find($invitationId);
        $fresh?->refreshStatus();

        $creatorId = $invitation->getAttribute('created_by');
        if ($creatorId !== null && (int) $creatorId !== $userId) {
            $this->notify(
                'info',
                [(int) $creatorId],
                'Invitation utilisée',
                sprintf('%s a rejoint « %s » via votre lien d’invitation.', $user->getName(), $group->getName()),
                self::REQUESTS_URL,
                $userId
            );
        }

        return $membership;
    }

    // ============================================
    // DEMANDES D'ADHÉSION
    // ============================================

    public function requestToJoin(Group $group, User $user, ?string $message = null): GroupJoinRequest
    {
        $groupId = (int) $group->getKey();
        $userId = (int) $user->getKey();

        if (!$user->is_active()) {
            throw new E('Un compte inactif ne peut pas rejoindre un groupe.', E::INACTIVE_ACCOUNT);
        }
        if ($group->hasMember($user)) {
            throw new E('Vous êtes déjà membre de ce groupe.', E::ALREADY_MEMBER);
        }
        if (!$group->isJoinable()) {
            throw new E('Ce groupe est public : vous pouvez le rejoindre directement.', E::GROUP_OPEN);
        }
        if (GroupJoinRequest::findPending($groupId, $userId) !== null) {
            throw new E('Une demande est déjà en attente pour ce groupe.', E::DUPLICATE_REQUEST);
        }
        if (GroupJoinRequest::countPendingForUser($userId) >= self::MAX_PENDING_REQUESTS_PER_USER) {
            throw new E('Vous avez trop de demandes en attente. Attendez une réponse ou annulez-en.', E::TOO_MANY_REQUESTS);
        }

        $rejected = GroupJoinRequest::lastRejection($groupId, $userId);
        if ($rejected !== null) {
            $since = strtotime((string) $rejected->getAttribute('reviewed_at'));
            if ($since !== false && $since + self::REQUEST_COOLDOWN_HOURS * 3600 > time()) {
                throw new E('Votre précédente demande a été refusée. Réessayez plus tard.', E::COOLDOWN);
            }
        }

        $message = $message === null ? null : trim(strip_tags($message));
        $message = ($message === null || $message === '') ? null : mb_substr($message, 0, self::MESSAGE_MAX);
        $now = date('Y-m-d H:i:s');

        $request = GroupJoinRequest::create([
            'group_id' => $groupId,
            'user_id' => $userId,
            'message' => $message,
            'status' => GroupJoinRequest::STATUS_PENDING,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->notify(
            'pending',
            $this->requestRecipients($group, $userId),
            'Nouvelle demande d’adhésion',
            sprintf('%s demande à rejoindre « %s ».%s', $user->getName(), $group->getName(), $message !== null ? ' Message : ' . $message : ''),
            self::REQUESTS_URL,
            $userId
        );

        return $request;
    }

    public function approveRequest(GroupJoinRequest $request, User $actor): ?GroupUser
    {
        $group = $request->group() ?? throw new E('Groupe introuvable.', E::INVALID);
        $this->assertCanReview($actor, $group);
        $this->assertPending($request);

        $requester = $request->user();
        if ($requester === null || !$requester->is_active()) {
            throw new E('Le compte du demandeur n’est plus actif.', E::INACTIVE_ACCOUNT);
        }

        $membership = null;
        $now = date('Y-m-d H:i:s');

        GroupJoinRequest::table()->transactionOrThrow(function () use (&$membership, $request, $group, $requester, $actor, $now): void {
            $membership = $group->addMember($requester, GroupUser::ROLE_MEMBER);
            $request->update([
                'status' => GroupJoinRequest::STATUS_APPROVED,
                'reviewed_by' => (int) $actor->getKey(),
                'reviewed_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $this->notify(
            'success',
            [(int) $requester->getKey()],
            'Demande acceptée',
            sprintf('Votre demande pour rejoindre « %s » a été acceptée.', $group->getName()),
            self::MY_GROUPS_URL,
            (int) $actor->getKey()
        );

        return $membership;
    }

    public function rejectRequest(GroupJoinRequest $request, User $actor): void
    {
        $group = $request->group() ?? throw new E('Groupe introuvable.', E::INVALID);
        $this->assertCanReview($actor, $group);
        $this->assertPending($request);

        $now = date('Y-m-d H:i:s');
        $request->update([
            'status' => GroupJoinRequest::STATUS_REJECTED,
            'reviewed_by' => (int) $actor->getKey(),
            'reviewed_at' => $now,
            'updated_at' => $now,
        ]);

        $this->notify(
            'warning',
            [(int) $request->getAttribute('user_id')],
            'Demande refusée',
            sprintf('Votre demande pour rejoindre « %s » n’a pas été retenue.', $group->getName()),
            self::MY_GROUPS_URL,
            (int) $actor->getKey()
        );
    }

    public function cancelRequest(GroupJoinRequest $request, User $user): void
    {
        if ((int) $request->getAttribute('user_id') !== (int) $user->getKey()) {
            throw new GateException('Cette demande ne vous appartient pas.');
        }
        $this->assertPending($request);

        $request->update([
            'status' => GroupJoinRequest::STATUS_CANCELLED,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Destinataires d'une demande : administrateurs du groupe (rôle « admin » du pivot,
     * propriétaire exclu) ; à défaut, le propriétaire. Seuls les comptes actifs autorisés
     * à recevoir des notifications sont retenus — sauf le propriétaire, repli ultime.
     *
     * @return list<int>
     */
    public function requestRecipients(Group $group, int $exceptUserId = 0): array
    {
        $ownerId = $group->ownerId();

        $adminIds = array_values(array_diff(
            GroupUser::userIdsForGroup((int) $group->getKey(), GroupUser::ROLE_ADMIN),
            $ownerId !== null ? [$ownerId] : []
        ));

        $eligible = [];
        foreach ($adminIds as $id) {
            $admin = User::find($id);
            if ($admin !== null && $admin->is_active() && $admin->hasPermission('notifications.recieve')) {
                $eligible[] = $id;
            }
        }

        if ($eligible === [] && $ownerId !== null) {
            $eligible = [$ownerId];
        }

        return array_values(array_diff($eligible, [$exceptUserId]));
    }

    // ============================================
    // MAINTENANCE (à appeler depuis un cron quotidien)
    // ============================================

    /**
     * @return array{invitations: int, requests: int}
     */
    public function expireStale(): array
    {
        $now = date('Y-m-d H:i:s');

        $invitations = GroupInvitation::table()
            ->where('status', '=', GroupInvitation::STATUS_ACTIVE)
            ->where('expires_at', '<=', $now)
            ->update(['status' => GroupInvitation::STATUS_EXPIRED, 'updated_at' => $now]);

        $requests = GroupJoinRequest::table()
            ->where('status', '=', GroupJoinRequest::STATUS_PENDING)
            ->where('created_at', '<', date('Y-m-d H:i:s', time() - self::REQUEST_TTL_DAYS * 86400))
            ->update(['status' => GroupJoinRequest::STATUS_EXPIRED, 'updated_at' => $now]);

        return ['invitations' => (int) $invitations, 'requests' => (int) $requests];
    }

    // ============================================
    // INTERNE
    // ============================================

    private function resolveUsable(string $token): GroupInvitation
    {
        $invitation = GroupInvitation::findByToken($token);

        if ($invitation === null) {
            throw new E('Invitation invalide.', E::INVALID);
        }

        $invitation->refreshStatus();

        return match ($invitation->effectiveStatus()) {
            GroupInvitation::STATUS_ACTIVE => $invitation,
            GroupInvitation::STATUS_REVOKED => throw new E('Cette invitation a été révoquée.', E::REVOKED),
            GroupInvitation::STATUS_EXPIRED => throw new E('Cette invitation a expiré.', E::EXPIRED),
            default => throw new E('Cette invitation a atteint son nombre maximal d’utilisations.', E::EXHAUSTED),
        };
    }

    /**
     * Incrémente uses_count de façon atomique : l'UPDATE n'aboutit que si le compteur
     * n'a pas bougé depuis la lecture. Le nombre de lignes modifiées est vérifié pour
     * qu'une seule requête concurrente puisse consommer cette utilisation.
     */
    private function claimUse(GroupInvitation $invitation): void
    {
        $id = (int) $invitation->getKey();
        $used = $invitation->usesCount();
        $max = $invitation->maxUses();
        if ($max !== null && $used >= $max) {
            throw new E('Cette invitation a atteint son nombre maximal d’utilisations.', E::EXHAUSTED);
        }

        $affected = GroupInvitation::table()
            ->where('id', '=', $id)
            ->where('status', '=', GroupInvitation::STATUS_ACTIVE)
            ->where('uses_count', '=', $used)
            ->update(['uses_count' => $used + 1, 'updated_at' => date('Y-m-d H:i:s')]);

        if (!$affected) {
            throw new E('Cette invitation vient d’être utilisée ou révoquée. Réessayez.', E::EXHAUSTED);
        }
    }

    private function assertCanReview(User $actor, Group $group): void
    {
        if (!$this->canReview($actor, $group)) {
            throw new GateException('Vous n’avez pas le droit de traiter les demandes de ce groupe.');
        }
    }

    private function assertPending(GroupJoinRequest $request): void
    {
        if (!$request->isPending()) {
            throw new E('Cette demande a déjà été traitée.', E::NOT_PENDING);
        }
    }

    /**
     * @param iterable<mixed> $raw
     * @return list<string>
     */
    private function normalizeEmails(iterable $raw): array
    {
        $emails = [];
        foreach ($raw as $value) {
            $email = mb_strtolower(trim((string) $value));
            if ($email === '') {
                continue;
            }
            if (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new E("Adresse e-mail invalide : {$email}", E::INVALID);
            }
            $emails[$email] = true;
        }

        $emails = array_keys($emails);
        if (count($emails) > self::MAX_EMAILS) {
            throw new E('Maximum ' . self::MAX_EMAILS . ' adresses par invitation.', E::LIMIT);
        }

        return $emails;
    }

    /**
     * Une notification qui échoue ne doit jamais annuler une adhésion déjà validée.
     *
     * @param list<int> $userIds
     */
    private function notify(string $type, array $userIds, string $title, string $message, string $url, ?int $by): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return;
        }

        try {
            Notification::send(
                $type,
                ['title' => $title, 'message' => $message, 'url' => $url],
                Audience::users($userIds),
                $by
            );
        } catch (Throwable $e) {
            error_log('[GroupInvitationService] notification non envoyée : ' . $e->getMessage());
        }
    }
}
