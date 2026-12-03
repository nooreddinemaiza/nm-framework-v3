<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Audience;
use App\Models\Conversation;
use App\Models\ConversationMessageReceipt;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Core\Debug\Debug;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\Support\Date;
use Core\View\ViewFactory;
use InvalidArgumentException;

final class GroupMembershipController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {}

    public function index(Request $request)
    {
        $user = $this->requireUser();
        $userId = (int) $user->getKey();
        $messagingEnabled = $this->messagingEnabled();
        $groups = Group::forUser($user);
        $groupIds = array_map(static fn(Group $group): int => (int) $group->getKey(), $groups);
        $ownerIds = array_values(array_unique(array_filter(array_map(
            static fn(Group $group): ?int => $group->ownerId(),
            $groups
        ))));

        $memberCounts = [];
        $administratorsByGroup = [];
        $conversationByGroup = [];
        $adminIds = $ownerIds;
        if ($groupIds !== []) {
            foreach (
                GroupUser::table()
                    ->select('group_id')
                    ->selectRaw('COUNT(*) AS member_count')
                    ->whereIn('group_id', $groupIds)
                    ->groupBy('group_id')
                    ->get() as $count
            ) {
                $memberCounts[(int) $count->getAttribute('group_id')] = (int) $count->getAttribute('member_count');
            }

            foreach (
                GroupUser::table()
                    ->whereIn('group_id', $groupIds)
                    ->where('role_in_group', '=', GroupUser::ROLE_ADMIN)
                    ->select('group_id', 'user_id')
                    ->get() as $membership
            ) {
                $groupId = (int) $membership->getAttribute('group_id');
                $adminId = (int) $membership->getAttribute('user_id');
                $administratorsByGroup[$groupId][] = $adminId;
                $adminIds[] = $adminId;
            }

            if ($messagingEnabled) {
                // Conversation de groupe active (la plus récente) pour chaque groupe.
                foreach (
                    Conversation::table()
                        ->whereIn('group_id', $groupIds)
                        ->where('status', '=', 'active')
                        ->select('id', 'group_id')
                        ->orderBy('created_at', 'DESC')
                        ->get() as $conversation
                ) {
                    $groupId = (int) $conversation->getAttribute('group_id');
                    $conversationByGroup[$groupId] ??= (int) $conversation->getKey();
                }
            }
        }

        $unreadByConversation = $conversationByGroup === []
            ? []
            : ConversationMessageReceipt::unreadCountsByConversation($userId, array_values($conversationByGroup));

        $adminIds = array_values(array_unique($adminIds));
        $admins = $adminIds === []
            ? []
            : User::table()->whereIn('id', $adminIds)->select('id', 'name')->get();
        $adminNames = [];
        foreach ($admins as $admin) {
            $adminNames[(int) $admin->getKey()] = (string) $admin->getAttribute('name');
        }

        $canSendNotifications = $user->hasPermission('notifications.send');

        $rows = [];
        foreach ($groups as $group) {
            $groupId = (int) $group->getKey();
            $groupAdminIds = $administratorsByGroup[$groupId] ?? [];
            if ($group->ownerId() !== null) {
                $groupAdminIds[] = $group->ownerId();
            }
            $groupAdminIds = array_values(array_unique($groupAdminIds));
            $isAdmin = $group->isAdmin($user);
            $conversationId = $conversationByGroup[$groupId] ?? null;
            $isSystem = $group->isSystemAccess($user);
            $rows[] = [
                'id' => $groupId,
                'name' => $group->getName(),
                'image' => $group->imageUrl(),
                // 'image' => "/dashboard/assets/group-image/" . ($item->profile_image ?? "default.png"),
                'description' => (string) ($group->getAttribute('description') ?? ''),
                'member_count' => $memberCounts[$groupId] ?? 0,
                'administrators' => array_values(array_filter(array_map(
                    static fn(int $adminId): ?string => $adminNames[$adminId] ?? null,
                    $groupAdminIds
                ))),

                'is_system' => $isSystem,
                'my_role_label' => $isSystem ? 'Système' : null,
                'can_leave' => $group->canLeave($user),
                'is_admin' => $isAdmin,
                'can_start_conversation' => $messagingEnabled && ($user->isSuper() || $isAdmin),
                'can_send_notification' => $isAdmin && $canSendNotifications,
                'is_owner' => $group->isOwnedBy($user),
                'conversation_id' => $conversationId,
                'unread_messages' => $conversationId === null ? 0 : (int) ($unreadByConversation[$conversationId] ?? 0),
            ];
        }
        $csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
        $permissions = $user->effectivePermissions('string');

        return $this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Mes groupes',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'permissions' => $permissions,
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'groups' => $rows,
            'canInvite' => $this->canPerform($user, 'group.invite'),
            'currentUserId' => $userId,
            'activeNavTab' => 'my-groups',
            'content_name' => 'dashboard.my-groups',
            'showHome' => true,
            'breadcrumbs' => [['label' => 'Mes groupes']],
        ]);
    }
    public function join(Request $request)
    {
        $this->register_csrf($this->session);
        /**
         * @var User $user
         */
        $user = app()->user();
        $permissions = $user->effectivePermissions();

        return $this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Mes groupes',
            'csrf_token' => $this->csrfManager->generateToken(),
            'user' => $user->toArray(),
            'permissions' => $permissions,
            'token' => $request->attribute('token'),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'canInvite' => $this->canPerform($user, 'group.invite'),
            'activeNavTab' => 'my-groups',
            'content_name' => 'dashboard.group-invites',
            'showHome' => true,
            'breadcrumbs' => [['label' => 'Mes groupes']],
        ]);
    }
    private function canPerform(User $user, string $permission): bool
    {
        return $user->isSuper()
            || (
                $user->highestRoleLevel() >= User::MODERATOR_LEVEL
                && $user->hasPermission('group.management')
                && $user->hasPermission($permission)
            );
    }
    /**
     * Notifications reçues par l'utilisateur et adressées à ce groupe.
     * GET ?group_id=&page=  (lecture seule, protégée par la session).
     */
    public function notifications(Request $request)
    {
        $user = $this->requireUser();

        try {
            $group = $this->memberGroup($this->validatedId($request->query('group_id')), $user);
            $page = min(100000, max(1, (int) $request->query('page', 1)));
            $result = Notification::paginateForGroup((int) $user->getKey(), (int) $group->getKey(), $page, 15);

            return $this->jsonResponse([
                'success' => true,
                'data' => array_map($this->toItem(...), $result['data']),
                'meta' => $result['meta'],
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'errors' => $exception->getMessage()], 422);
        }
    }

    /**
     * Envoi d'une notification aux membres du groupe par un administrateur du groupe
     * disposant de la permission « notifications.send ».
     */
    public function sendNotification(Request $request)
    {
        $user = $this->requireUser();
        $this->register_csrf($this->session);

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                [ 'group_id', 'title', 'message', 'type', 'url'],
                [
                    'group_id' => 'required|integer|min:1',
                    'title' => 'required|string|min:5|max:150|no_html',
                    'message' => 'required|string|min:10|max:5000|no_html',
                    'type' => 'required|in:success,alert,info,danger,warning,default,pending|no_sql|no_html',
                    'url' => 'nullable|url|min:5|no_sql|no_html',
                ],
                [
                    'group_id' => 'Groupe',
                    'title' => 'Le titre',
                    'message' => 'Le corps',
                ]
            );

            $group = $this->memberGroup($this->validatedId($body['group_id']), $user);
            if (!$group->isAdmin($user) || !$user->hasPermission('notifications.send')) {
                throw new GateException();
            }

            $notification = Notification::send(
                trim((string) $body['type']),
                [
                    'title' => trim((string) $body['title']),
                    'message' => trim((string) $body['message']),
                    'url' => trim((string) ($body['url'] ?? '')),
                ],
                [Audience::group($group)],
                (int) $user->getKey(),
            );

            return $this->jsonResponse([
                'success' => true,
                'message' => 'La notification a été envoyée aux membres du groupe.',
                'recipients' => count($notification->resolveUserIds()),
            ]);
        } catch (GateException) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => 'Seul un administrateur du groupe autorisé à envoyer des notifications peut le faire.',
            ], 403);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $this->errorsOf($exception),
            ], 422);
        }
    }

    public function leave(Request $request)
    {
        $user = $this->requireUser();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id'],
                ['group_id' => 'required|numeric|min:1']
            );

            $groupId = filter_var($body['group_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $group = $groupId === false ? null : Group::find($groupId);

            if (!$user->hasPermission("group.leave")) {
                throw new GateException();
            }

            if ($group === null || !$group->canLeave($user)) {
                throw new InvalidArgumentException(
                    'Vous ne pouvez pas quitter ce groupe : votre rôle doit atteindre celui de ses administrateurs.'
                );
            }
            if (!$user->leaveGroup($group)) {
                throw new InvalidArgumentException('Impossible de quitter ce groupe.');
            }

            return $this->jsonResponse(['success' => true, 'message' => 'Vous avez quitté le groupe.']);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'errors' => $this->errorsOf($exception)], 422);
        }
    }

    public function joinPublic(Request $request)
    {
        $user = $this->requireUser();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id'],
                ['group_id' => 'required|integer|min:1']
            );

            $group = Group::find($this->validatedId($body['group_id']));
            if ($group === null || $group->isPrivate() || $group->isJoinable()) {
                throw new NotFoundHttpException();
            }
            if (!$user->is_active() || !$user->canJoinGroup($group)) {
                throw new InvalidArgumentException('Vous ne pouvez pas rejoindre ce groupe.');
            }
            if (!($user->joinGroup($group) instanceof GroupUser)) {
                throw new InvalidArgumentException('Impossible de rejoindre ce groupe.');
            }

            return $this->jsonResponse([
                'success' => true,
                'message' => 'Vous avez rejoint le groupe.',
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $this->errorsOf($exception),
            ], 422);
        }
    }

    // ============================================
    // INTERNE
    // ============================================

    /**
     * Membres d'un groupe (réservé aux membres du groupe).
     * GET ?group_id=&page=&q=
     */
    public function members(Request $request)
    {
        $user = $this->requireUser();

        try {
            $group = $this->memberGroup($this->validatedId($request->query('group_id')), $user);
            $groupId = (int) $group->getKey();
            $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
            $page = min(100000, max(1, (int) $request->query('page', 1)));

            $query = User::table('users as u')
                ->join('group_user as gu', 'gu.user_id', '=', 'u.id')
                ->where('gu.group_id', '=', $groupId)
                ->select(
                    'u.id',
                    'u.name',
                    'u.username',
                    'u.profile_image',
                    'u.last_seen_at',
                    'u.is_active',
                    'gu.role_in_group',
                    'gu.joined_at'
                )
                ->orderBy('gu.role_in_group', 'ASC') // « admin » avant « member »
                ->orderBy('u.name', 'ASC');
            if ($search !== '') {
                $query->where(function ($filter) use ($search): void {
                    $filter->where('u.name', 'LIKE', '%' . $search . '%')
                        ->orWhere('u.username', 'LIKE', '%' . $search . '%');
                });
            }

            $paginated = $query->paginate($page, 20);
            if ($paginated->currentPage() > $paginated->lastPage()) {
                $paginated = $query->paginate($paginated->lastPage(), 20);
            }

            $members = $paginated->items();
            $ids = array_map(static fn(User $member): int => (int) $member->getKey(), $members);
            $roles = $this->roleSummariesForUsers($ids);
            $messagingEnabled = $this->messagingEnabled();
            $conversations = $messagingEnabled
                ? $this->directConversationIds($user, $ids)
                : [];
            $canManage = $this->canManageMembers($user, $group);
            $me = (int) $user->getKey();

            $rows = [];

            $threshold = time() - User::ONLINE_WINDOW_MINUTES * 60;

            $rows = array_map(function ($item) use (
                $threshold,
                $me,
                $user,
                $canManage,
                $group,
                $roles,
                $conversations,
                $messagingEnabled
            ) {

                $id = (int) $item->getKey();
                $groupRole = (string) $item->getAttribute('role_in_group');
                $isOwner = $group->ownerId() === $id;
                $isMe = $id === $me;
                $isActive = (bool) $item->getAttribute('is_active');

                $row = new \stdClass();
                $seen = $item->last_seen_at ? strtotime((string) $item->last_seen_at) : null;
                $cut = $item->force_logout_at ? strtotime((string) $item->force_logout_at) : null;

                // En ligne = activité récente ET pas de déconnexion forcée postérieure.
                $row->online = $seen !== null && $seen >= $threshold && ($cut === null || $cut < $seen);

                $row->profile_image = "/dashboard/assets/profile-image/" . ($item->profile_image ?? "default.png");
                $row->last_activity = $item->last_activity ? Date::diffForHumans($item->last_activity) : "-";
                $row->id = $id;
                $row->name = (string) $item->name;
                $row->username = (string) $item->username;
                $row->is_active = $isActive;
                $row->group_role = $groupRole;
                $row->app_role = $roles[$id]['name'] ?? null;
                $row->is_owner = $isOwner;
                $row->is_admin = $isOwner || $groupRole === GroupUser::ROLE_ADMIN;
                $row->is_me = $isMe;
                $row->joined_at = $item->joined_at;
                $row->conversation_id = $conversations[$id] ?? null;
                $row->can_message = $messagingEnabled && $isActive && !$isMe;
                $row->can_remove = $canManage && !$isMe && !$isOwner
                    && $this->canRemove($user, $group, $roles[$id]['level'] ?? User::MEMBER_LEVEL, $groupRole);

                return $row;
            }, $paginated->items());

            return $this->jsonResponse([
                'success' => true,
                'data' => $rows,
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'last_page' => $paginated->lastPage(),
                    'total' => $paginated->total(),
                ],
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'errors' => $exception->getMessage()], 422);
        }
    }

    /**
     * Retire un membre du groupe (administrateur du groupe + permission « group.setMember »).
     */
    public function removeMember(Request $request)
    {
        $user = $this->requireUser();
        $this->register_csrf($this->session);

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id', 'user_id'],
                [
                    'group_id' => 'required|numeric|min:1',
                    'user_id' => 'required|numeric|min:1',
                ]
            );

            $group = $this->memberGroup($this->validatedId($body['group_id']), $user);
            if (!$this->canManageMembers($user, $group)) {
                throw new GateException();
            }

            $targetId = $this->validatedId($body['user_id']);
            if ($targetId === (int) $user->getKey()) {
                throw new InvalidArgumentException('Pour vous retirer vous-même, utilisez « Quitter le groupe ».');
            }
            $target = User::find($targetId);
            if ($target === null) {
                throw new InvalidArgumentException('Utilisateur introuvable.');
            }
            if ($group->isOwnedBy($target)) {
                throw new InvalidArgumentException('Le propriétaire ne peut pas être retiré du groupe.');
            }
            $membership = $group->membership($target);
            if ($membership === null) {
                throw new InvalidArgumentException('Cet utilisateur n’est pas membre de ce groupe.');
            }
            if (!$this->canRemove($user, $group, $target->highestRoleLevel(), $membership->getRole())) {
                throw new InvalidArgumentException('Vous ne pouvez pas retirer ce membre.');
            }
            if (!$group->removeMember($target)) {
                throw new InvalidArgumentException('Le membre n’a pas pu être retiré du groupe.');
            }

            return $this->jsonResponse([
                'success' => true,
                'message' => 'Le membre a été retiré du groupe. Son compte est conservé.',
                'member_count' => $group->membersCount(),
            ]);
        } catch (GateException) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => 'Vous n’avez pas le droit de retirer des membres de ce groupe.',
            ], 403);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse(['success' => false, 'errors' => $this->errorsOf($exception)], 422);
        }
    }

    private function canManageMembers(User $user, Group $group): bool
    {
        return $group->isAdmin($user) && $user->hasPermission('group.setMember');
    }

    /**
     * Un autre administrateur du groupe ne peut être retiré que par le propriétaire ;
     * on ne retire jamais un compte de niveau supérieur au sien.
     */
    private function canRemove(User $actor, Group $group, int $targetLevel, string $targetGroupRole): bool
    {
        if ($targetLevel > $actor->highestRoleLevel()) {
            return false;
        }

        return $targetGroupRole !== GroupUser::ROLE_ADMIN || $group->isOwnedBy($actor);
    }

    /**
     * Ids des utilisateurs actuellement connectés, ou null si la présence n'est pas suivie.
     *
     * À BRANCHER : la source de présence n'est pas connue (colonne last_seen/last_activity,
     * table de sessions, serveur WebSocket…). Tant que cette méthode renvoie null, la vue
     * affiche « Statut indisponible ».
     *
     * @param list<int> $userIds
     * @return list<int>|null
     */
    private function onlineUserIds(array $userIds): ?array
    {
        return null;
    }

    /**
     * Conversation directe active entre l'utilisateur et chaque candidat.
     *
     * @param list<int> $candidateIds
     * @return array<int, int> user_id => conversation_id
     */
    private function directConversationIds(User $user, array $candidateIds): array
    {
        if ($candidateIds === []) {
            return [];
        }

        $result = [];
        foreach (
            Conversation::table('conversations as c')
                ->join('conversation_user as mine', 'mine.conversation_id', '=', 'c.id')
                ->join('conversation_user as other', 'other.conversation_id', '=', 'c.id')
                ->where('mine.user_id', '=', (int) $user->getKey())
                ->whereNull('mine.left_at')
                ->whereIn('other.user_id', $candidateIds)
                ->whereNull('other.left_at')
                ->where('c.is_group', '=', 0)
                ->where('c.status', '=', 'active')
                ->select('other.user_id as other_user_id', 'c.id as conversation_id')
                ->orderBy('c.updated_at', 'DESC')
                ->get() as $row
        ) {
            $result[(int) $row->getAttribute('other_user_id')] ??= (int) $row->getAttribute('conversation_id');
        }

        return $result;
    }

    private function messagingEnabled(): bool
    {
        return (bool) env('DB_ON')
            && app()->get(\Core\Services\Registry\IndependentServiceManager::class)->isEnabled('messaging');
    }

    /**
     * Rôle applicatif le plus élevé de chaque utilisateur.
     *
     * @param list<int> $userIds
     * @return array<int, array{name: string, slug: string, level: int}>
     */
    private function roleSummariesForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $roles = Role::table('roles as r')
            ->join('role_user as ru', 'ru.role_id', '=', 'r.id')
            ->whereIn('ru.user_id', $userIds)
            ->select('ru.user_id', 'r.name', 'r.slug', 'r.level')
            ->orderBy('ru.user_id', 'ASC')
            ->orderBy('r.level', 'DESC')
            ->get();

        $summaries = [];
        foreach ($roles as $role) {
            $id = (int) $role->getAttribute('user_id');
            $summaries[$id] ??= [
                'name' => (string) $role->getAttribute('name'),
                'slug' => (string) $role->getAttribute('slug'),
                'level' => (int) $role->getAttribute('level'),
            ];
        }

        return $summaries;
    }

    private function memberGroup(int $groupId, User $user): Group
    {
        $group = Group::find($groupId);
        if ($group === null || !$group->hasAccess($user)) {
            throw new NotFoundHttpException();
        }

        return $group;
    }

    private function errorsOf(\Throwable $exception): mixed
    {
        if (
            ($exception instanceof InputErrorException || $exception instanceof InvalidCredentianlsException)
            && ($errors = $exception->getErrors())
        ) {
            return $errors;
        }

        return $exception->getMessage();
    }

    private function toItem(Notification $notification): \stdClass
    {
        $data = $notification->getAttribute('data', []);
        if (is_string($data)) {
            $data = json_decode($data, true) ?: [];
        }

        $item = new \stdClass();
        $item->id = $notification->getAttribute('id');
        $item->type = $notification->getAttribute('type');
        $item->time = Date::diffForHumans($notification->getAttribute('time'));
        $item->title = $data['title'] ?? null;
        $item->message = $data['message'] ?? null;
        $item->url = $data['url'] ?? null;
        $item->read = $notification->getAttribute('read') !== null;

        return $item;
    }

    private function validatedId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('Identifiant de groupe invalide.');
        }

        return $id;
    }

    private function requireUser(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active()) {
            throw new NotFoundHttpException();
        }

        return $user;
    }
}
