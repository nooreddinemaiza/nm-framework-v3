<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Exceptions\InvitationException;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\GroupInvitationEmail;
use App\Models\GroupInvitationUse;
use App\Models\GroupJoinRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\GroupInvitationService;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\QrCode\QrCode;
use Core\View\ViewFactory;
use InvalidArgumentException;

/**
 * Endpoints JSON : invitations (côté admin), utilisation d'un lien (côté invité)
 * et demandes d'adhésion. Même squelette que GroupMembershipController.
 */
final class GroupInvitationController extends Controller
{
    public function __construct(
        private readonly SessionInterface $session,
        private readonly GroupInvitationService $service,
        private readonly ViewFactory $factory,
    ) {}

    // ---------- Invitations (admin) ----------

    /** GET ?group_id= */
    public function index(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $group = $this->managedGroup($this->validatedId($request->query('group_id')), $user);
            if (!$this->service->canInvite($user, $group)) {
                throw new GateException();
            }

            $rows = array_map(static function (GroupInvitation $i): array {
                return [
                    'id' => (int) $i->getKey(),
                    'label' => $i->getAttribute('label'),
                    'status' => $i->effectiveStatus(),
                    'uses_count' => $i->usesCount(),
                    'max_uses' => $i->maxUses(),
                    'registration_role' => $i->registrationRole(),
                    'restricted' => $i->isRestricted(),
                    'emails' => $i->allowedEmails(),
                    'expires_at' => (string) $i->getAttribute('expires_at'),
                    'created_at' => (string) $i->getAttribute('created_at'),
                ];
            }, GroupInvitation::forGroup((int) $group->getKey()));

            return $this->jsonResponse(['success' => true, 'data' => $rows]);
        });
    }

    /** POST group_id, account_type?, registration_role?, ttl_minutes?, max_uses?, emails[]?, label? */
    public function create(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $raw = $request->isJson() ? $request->json() : $request->all();

            $body = $this->validatePost(
                $raw,
                ['group_id', 'account_type', 'registration_role', 'ttl_minutes', 'max_uses', 'label'],
                [
                    'group_id' => 'required|integer|min:1',
                    'account_type' => 'nullable|in:existing,create_account',
                    'registration_role' => 'nullable|string|max:100|no_sql|no_html',
                    'ttl_minutes' => 'nullable|integer|min:5',
                    'max_uses' => 'nullable|integer|min:1',
                    'label' => 'nullable|string|max:100|no_html',
                ]
            );
            $group = $this->managedGroup($this->validatedId($body['group_id']), $user);

            $result = $this->service->createInvitation($group, $user, [
                'ttl_minutes' => $body['ttl_minutes'] ?? null ?: GroupInvitationService::DEFAULT_TTL_MINUTES,
                'max_uses' => $body['max_uses'] ?? null,
                'account_type' => $body['account_type'] ?? 'existing',
                'registration_role' => $body['registration_role'] ?? null,
                'label' => $body['label'] ?? null,
                // Liste d'e-mails : validée une à une par le service.
                'emails' => (array) ($raw['emails'] ?? []),
            ]);

            return $this->jsonResponse([
                'success' => true,
                'message' => 'Invitation créée. Copiez le lien maintenant : il ne sera plus affiché.',
                'link' => $this->absolute($result['path']),
                'qr_code' => QrCode::for($this->absolute($result['path']))->toDataUri(),
                'invitation_id' => (int) $result['invitation']->getKey(),
                'expires_at' => (string) $result['invitation']->getAttribute('expires_at'),
            ], 201);
        });
    }

    /** GET — rôles que l'utilisateur peut accorder via une invitation de création. */
    public function creationRoles()
    {
        return $this->run(function () {
            $user = $this->requireUser();
            $roles = $user->highestRoleLevel() < User::MODERATOR_LEVEL
                ? []
                : array_map(static fn(Role $role): array => [
                    'slug' => $role->getSlug(),
                    'name' => $role->getName(),
                    'level' => $role->getLevel(),
                ], Role::belowLevel($user->highestRoleLevel()));

            return $this->jsonResponse(['success' => true, 'data' => $roles]);
        });
    }

    /** GET public — formulaire de création de compte associé à un lien. */
    public function registrationPage(Request $request)
    {
        $this->register_csrf($this->session, 'token');
        $token = (string) $request->attribute('token', '');

        return $this->renderRegistrationPage($token);
    }

    /** POST public — crée le compte, consomme le lien et rejoint son groupe. */
    public function registerAccount(Request $request)
    {
        $this->register_csrf($this->session, 'token');
        $raw = $request->isJson() ? $request->json() : $request->all();
        $token = trim((string) ($raw['token'] ?? ''));

        try {
            $data = $this->validatePost(
                $raw,
                ['csrf_token', 'token', 'name', 'email', 'password'],
                [
                    'csrf_token' => 'required|no_sql|no_html',
                    'token' => 'required|string|min:20|max:128|no_html|no_sql',
                    'name' => 'required|min:6|max:120|not_in:admin,administrateur,administrator,root,superuser,webmaster,moderator,manager,director,ceo,cto,cfo,president,owner,founder,developer,support,helpdesk,info,contact|no_sql|no_html',
                    'email' => 'required|min:10|max:120|email|no_sql|no_html',
                    'password' => 'required|min:8|no_sql|no_html',
                ]
            );
            $this->service->registerAccount((string) $data['token'], [
                'name' => (string) $data['name'],
                'email' => (string) $data['email'],
                'password' => (string) $data['password'],
            ]);

            return $this->renderRegistrationPage((string) $data['token'], success: true);
        } catch (InputErrorException | InvalidCredentianlsException $exception) {
            $errors = $exception->getErrors() ?: ['form' => $exception->getMessage()];
        } catch (FailedProcessingException | InvalidArgumentException $exception) {
            $errors = ['form' => $exception->getMessage()];
        }

        return $this->renderRegistrationPage($token, $errors, [
            'name' => (string) ($raw['name'] ?? ''),
            'email' => (string) ($raw['email'] ?? ''),
        ]);
    }

    /** POST invitation_id */
    public function revoke(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['invitation_id'],
                ['invitation_id' => 'required|integer|min:1']
            );

            $invitation = GroupInvitation::find((int) $body['invitation_id']);
            if ($invitation === null) {
                throw new NotFoundHttpException();
            }
            $this->service->revokeInvitation($invitation, $user);

            return $this->jsonResponse(['success' => true, 'message' => 'Invitation révoquée.']);
        });
    }

    // ---------- Utilisation d'un lien (invité) ----------

    /** GET ?token=  — aperçu sans consommation */
    public function preview(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();

            return $this->jsonResponse([
                'success' => true,
                'data' => $this->service->preview((string) $request->query('token', ''), $user),
            ]);
        });
    }

    /** POST token */
    public function accept(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['token'],
                ['token' => 'required|string|min:20|max:128|no_html|no_sql']
            );

            $this->service->accept((string) $body['token'], $user);

            return $this->jsonResponse(['success' => true, 'message' => 'Bienvenue dans le groupe !']);
        });
    }

    // ---------- Demandes d'adhésion ----------

    /** POST group_id, message? */
    public function requestJoin(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id', 'message'],
                [
                    'group_id' => 'required|integer|min:1',
                    'message' => 'nullable|string|max:' . GroupInvitationService::MESSAGE_MAX . '|no_html',
                ]
            );

            $group = Group::find($this->validatedId($body['group_id']));
            if ($group === null) {
                throw new NotFoundHttpException();
            }
            $this->service->requestToJoin($group, $user, $body['message'] ?? null);

            return $this->jsonResponse(['success' => true, 'message' => 'Votre demande a été envoyée aux administrateurs du groupe.']);
        });
    }

    /** POST request_id */
    public function cancelRequest(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['request_id'],
                ['request_id' => 'required|integer|min:1']
            );

            $joinRequest = GroupJoinRequest::find((int) $body['request_id']);
            if ($joinRequest === null) {
                throw new NotFoundHttpException();
            }
            $this->service->cancelRequest($joinRequest, $user);

            return $this->jsonResponse(['success' => true, 'message' => 'Demande annulée.']);
        });
    }

    /** GET ?group_id= — demandes en attente (admin) */
    public function requests(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $group = $this->managedGroup($this->validatedId($request->query('group_id')), $user);
            if (!$this->service->canReview($user, $group)) {
                throw new GateException();
            }

            $rows = [];
            foreach (GroupJoinRequest::pendingForGroup((int) $group->getKey()) as $r) {
                $applicant = $r->user();
                $rows[] = [
                    'id' => (int) $r->getKey(),
                    'user_id' => (int) $r->getAttribute('user_id'),
                    'name' => $applicant?->getName(),
                    'message' => $r->getAttribute('message'),
                    'created_at' => (string) $r->getAttribute('created_at'),
                ];
            }

            return $this->jsonResponse(['success' => true, 'data' => $rows]);
        });
    }

    /** POST request_id, action = approve|reject */
    public function review(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['request_id', 'action'],
                [
                    'request_id' => 'required|integer|min:1',
                    'action' => 'required|in:approve,reject',
                ]
            );

            $joinRequest = GroupJoinRequest::find((int) $body['request_id']);
            if ($joinRequest === null) {
                throw new NotFoundHttpException();
            }

            if ($body['action'] === 'approve') {
                $this->service->approveRequest($joinRequest, $user);
                $message = 'Demande acceptée : l’utilisateur est maintenant membre.';
            } else {
                $this->service->rejectRequest($joinRequest, $user);
                $message = 'Demande refusée.';
            }

            return $this->jsonResponse(['success' => true, 'message' => $message]);
        });
    }

    // ── LISTE DES DEMANDES (filtrable sur tous les groupes) ─────
    public function joinRequests(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();

            $scope   = $this->resolveScope($request, $user);
            $page    = max(1, (int) $request->query('page', 1));
            $perPage = min(100, max(5, (int) $request->query('per_page', 10)));
            $q       = trim((string) $request->query('q', ''));
            $status  = (string) $request->query('status', 'all');

            // Groupes visibles par l'utilisateur (pour le dropdown)
            $groupsForSelect = $this->groupsForUser($user);

            // Si scope 'all' : tous les groupes visibles ; sinon un seul
            $groupIds = $scope === null
                ? array_map(fn($g) => (int) $g->getKey(), $groupsForSelect)
                : [$scope];

            if ($groupIds === []) {
                return $this->jsonResponse([
                    'success' => true,
                    'data' => [],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
                    'groups' => [],
                ]);
            }

            // Vérification de droits : l'utilisateur doit pouvoir modérer chaque groupe
            // (super-admin passe toujours)
            if (!$user->isSuper()) {
                foreach ($groupIds as $gid) {
                    $g = Group::find($gid);
                    if ($g === null || !$this->service->canReview($user, $g)) {
                        throw new GateException();
                    }
                }
            }

            $query = GroupJoinRequest::table()->whereIn('group_id', $groupIds);
            if ($status !== 'all') {
                $query->where('status', '=', $status);
            }
            if ($q !== '') {
                $query->search('message', $q);
            }

            $total = (clone $query)->count();

            $rows = $query
                ->orderBy('created_at', 'DESC')
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->get();

            // Map id => nom pour affichage
            $groupMap = [];
            foreach ($groupsForSelect as $g) {
                $groupMap[(int) $g->getKey()] = $g->getName();
            }

            $data = [];
            foreach ($rows as $r) {
                $applicant = $r->user();
                $data[] = [
                    'id'         => (int) $r->getKey(),
                    'user_id'    => (int) $r->getAttribute('user_id'),
                    'name'       => $applicant?->getName(),
                    'message'    => $r->getAttribute('message'),
                    'status'     => (string) $r->getAttribute('status'),
                    'group_id'   => (int) $r->getAttribute('group_id'),
                    'group_name' => $groupMap[(int) $r->getAttribute('group_id')] ?? null,
                    'created_at' => (string) $r->getAttribute('created_at'),
                ];
            }

            return $this->jsonResponse([
                'success' => true,
                'data'    => $data,
                'meta'    => [
                    'current_page' => $page,
                    'last_page'    => max(1, (int) ceil($total / $perPage)),
                    'per_page'     => $perPage,
                    'total'        => $total,
                ],
                'groups'  => array_map(fn($g) => [
                    'id' => (int) $g->getKey(),
                    'name' => $g->getName(),
                ], $groupsForSelect),
            ]);
        });
    }

    // ── LISTE DES INVITATIONS (filtrable sur tous les groupes) ─
    public function invitations(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();

            $scope   = $this->resolveScope($request, $user);
            $page    = max(1, (int) $request->query('page', 1));
            $perPage = min(100, max(5, (int) $request->query('per_page', 10)));
            $q       = trim((string) $request->query('q', ''));
            $status  = (string) $request->query('status', 'all');

            $groupsForSelect = $this->groupsForUser($user);

            $groupIds = $scope === null
                ? array_map(fn($g) => (int) $g->getKey(), $groupsForSelect)
                : [$scope];

            if ($groupIds === []) {
                return $this->jsonResponse([
                    'success' => true,
                    'data' => [],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
                    'groups' => [],
                ]);
            }

            if (!$user->isSuper()) {
                foreach ($groupIds as $gid) {
                    $g = Group::find($gid);
                    if ($g === null || !$this->service->canInvite($user, $g)) {
                        throw new GateException();
                    }
                }
            }

            $query = GroupInvitation::table()->whereIn('group_id', $groupIds);
            if ($status !== 'all') {
                $query->where('status', '=', $status);
            }
            if ($q !== '') {
                $query->search('label', $q);
            }

            $total = (clone $query)->count();
            $rows  = $query->orderBy('created_at', 'DESC')
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->get();

            $groupMap = [];
            foreach ($groupsForSelect as $g) {
                $groupMap[(int) $g->getKey()] = $g->getName();
            }

            $data = [];
            foreach ($rows as $i) {
                $data[] = [
                    'id'         => (int) $i->getKey(),
                    'label'      => $i->getAttribute('label'),
                    'status'     => $i->effectiveStatus(),
                    'uses_count' => $i->usesCount(),
                    'max_uses'   => $i->maxUses(),
                    'registration_role' => $i->registrationRole(),
                    'restricted' => $i->isRestricted(),
                    'emails'     => $i->allowedEmails(),
                    'group_id'   => (int) $i->getAttribute('group_id'),
                    'group_name' => $groupMap[(int) $i->getAttribute('group_id')] ?? null,
                    'expires_at' => (string) $i->getAttribute('expires_at'),
                    'created_at' => (string) $i->getAttribute('created_at'),
                ];
            }

            return $this->jsonResponse([
                'success' => true,
                'data'    => $data,
                'meta'    => [
                    'current_page' => $page,
                    'last_page'    => max(1, (int) ceil($total / $perPage)),
                    'per_page'     => $perPage,
                    'total'        => $total,
                ],
                'groups'  => array_map(fn($g) => [
                    'id' => (int) $g->getKey(),
                    'name' => $g->getName(),
                ], $groupsForSelect),
            ]);
        });
    }

    // ── COMPTEURS (scope global ou par groupe) ────────────────
    public function counts(Request $request)
    {
        return $this->run(function () use ($request) {
            $user    = $this->requireUser();
            $scope   = $this->resolveScope($request, $user);
            $groups  = $this->groupsForUser($user);

            $groupIds = $scope === null
                ? array_map(fn($g) => (int) $g->getKey(), $groups)
                : [$scope];

            if ($groupIds === []) {
                return $this->jsonResponse(['success' => true, 'requests' => 0, 'invitations' => 0, 'groups' => []]);
            }

            return $this->jsonResponse([
                'success'     => true,
                'requests'    => GroupJoinRequest::table()
                    ->whereIn('group_id', $groupIds)
                    ->where('status', '=', GroupJoinRequest::STATUS_PENDING)
                    ->count(),
                'invitations' => GroupInvitation::table()
                    ->whereIn('group_id', $groupIds)
                    ->count(),
                'groups'      => array_map(fn($g) => [
                    'id' => (int) $g->getKey(),
                    'name' => $g->getName(),
                ], $groups),
            ]);
        });
    }
    public function bulkDeleteRequests(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['ids'],
                ['ids' => 'required|array']
            );

            $ids = array_values(array_filter(array_map('intval', (array) $body['ids'])));
            if ($ids === []) throw new InvalidArgumentException('Aucun identifiant fourni.');

            // Vérification : l'utilisateur doit pouvoir modérer chaque demande
            $rows = GroupJoinRequest::table()->whereIn('id', $ids)->get();
            if (!$user->isSuper()) {
                foreach ($rows as $r) {
                    $g = Group::find((int) $r->getAttribute('group_id'));
                    if ($g === null || !$this->service->canReview($user, $g)) {
                        throw new GateException();
                    }
                }
            }

            $deleted = GroupJoinRequest::table()->whereIn('id', $ids)->delete();

            return $this->jsonResponse([
                'success' => true,
                'deleted' => (int) $deleted,
                'message' => sprintf('%d demande(s) supprimée(s).', $deleted),
            ]);
        });
    }

    public function bulkDeleteInvitations(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['ids'],
                ['ids' => 'required|array']
            );

            $ids = array_values(array_filter(array_map('intval', (array) $body['ids'])));
            if ($ids === []) throw new InvalidArgumentException('Aucun identifiant fourni.');

            $rows = GroupInvitation::table()->whereIn('id', $ids)->get();
            if (!$user->isSuper()) {
                foreach ($rows as $i) {
                    $g = Group::find((int) $i->getAttribute('group_id'));
                    if ($g === null || !$this->service->canInvite($user, $g)) {
                        throw new GateException();
                    }
                }
            }

            $count = 0;
            foreach ($ids as $id) {
                GroupInvitationEmail::table()->where('invitation_id', '=', $id)->delete();
                GroupInvitationUse::table()->where('invitation_id', '=', $id)->delete();
                $count += GroupInvitation::table()->where('id', '=', $id)->delete();
            }

            return $this->jsonResponse([
                'success' => true,
                'deleted' => $count,
                'message' => sprintf('%d invitation(s) supprimée(s).', $count),
            ]);
        });
    }

    /** POST request_id */
    public function deleteRequest(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['request_id'],
                ['request_id' => 'required|integer|min:1']
            );

            $joinRequest = GroupJoinRequest::find((int) $body['request_id']);
            if ($joinRequest === null) {
                throw new NotFoundHttpException();
            }

            $group = Group::find((int) $joinRequest->getAttribute('group_id'));
            if ($group === null || (!$user->isSuper() && !$this->service->canReview($user, $group))) {
                throw new GateException();
            }

            GroupJoinRequest::table()->where('id', '=', (int) $joinRequest->getKey())->delete();

            return $this->jsonResponse(['success' => true, 'message' => 'Demande supprimée.']);
        });
    }

    /** POST invitation_id */
    public function deleteInvitation(Request $request)
    {
        return $this->run(function () use ($request) {
            $user = $this->requireUser();
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['invitation_id'],
                ['invitation_id' => 'required|integer|min:1']
            );

            $invitation = GroupInvitation::find((int) $body['invitation_id']);
            if ($invitation === null) {
                throw new NotFoundHttpException();
            }

            $group = Group::find((int) $invitation->getAttribute('group_id'));
            if ($group === null || (!$user->isSuper() && !$this->service->canInvite($user, $group))) {
                throw new GateException();
            }

            $id = (int) $invitation->getKey();
            GroupInvitationEmail::table()->where('invitation_id', '=', $id)->delete();
            GroupInvitationUse::table()->where('invitation_id', '=', $id)->delete();
            GroupInvitation::table()->where('id', '=', $id)->delete();

            return $this->jsonResponse(['success' => true, 'message' => 'Invitation supprimée.']);
        });
    }

    /**
     * @return int|null  null = "tous les groupes", sinon id du groupe filtré
     */
    private function resolveScope(Request $request, User $user): ?int
    {
        $raw = (string) $request->query('group_id', 'all');
        if ($raw === '' || $raw === 'all') return null;

        $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) throw new InvalidArgumentException('Identifiant de groupe invalide.');

        // Vérification d'accès au groupe demandé
        $group = Group::find($id);
        if ($group === null) throw new NotFoundHttpException();

        if (
            !$user->isSuper()
            && !$group->isAdmin($user)
            && !$this->service->canReview($user, $group)
            && !$this->service->canInvite($user, $group)
        ) {
            throw new GateException();
        }

        return $id;
    }

    /**
     * Groupes que l'utilisateur peut administrer/modérer.
     * @return list<Group>
     */
    private function groupsForUser(User $user): array
    {
        if ($user->isSuper()) {
            return Group::allForSystem();
        }
        // Récupère les groupes où l'utilisateur est admin
        return array_values(array_filter(
            Group::forUser($user),
            fn(Group $g) => $g->isAdmin($user)
        ));
    }
    // ============================================
    // INTERNE
    // ============================================

    /**
     * Enveloppe commune : mappe les exceptions en réponses JSON.
     */
    private function run(callable $action)
    {
        try {
            return $action();
        } catch (GateException $e) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $e->getMessage() ?: 'Action non autorisée.',
            ], 403);
        } catch (InvitationException | FailedProcessingException $e) {
            return $this->jsonResponse(['success' => false, 'errors' => $e->getMessage(), 'code' => $e->reason], 422);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(['success' => false, 'errors' => $e->getErrors() ?: $e->getMessage()], 422);
        } catch (InvalidArgumentException $e) {
            return $this->jsonResponse(['success' => false, 'errors' => $e->getMessage()], 422);
        }
    }

    private function managedGroup(int $groupId, User $user): Group
    {
        $group = Group::find($groupId);
        if ($group === null || (!$user->isSuper() && !$group->isAdmin($user))) {
            throw new NotFoundHttpException();
        }

        return $group;
    }

    private function absolute(string $path): string
    {
        $base = rtrim((string) ($_ENV['APP_URL'] ?? ''), '/');

        return $base . (str_starts_with($path, GroupInvitationService::REGISTRATION_PATH)
            ? $path
            : '/dashboard/account' . $path);
    }

    /**
     * @param array<string, mixed> $errors
     * @param array{name?: string, email?: string} $old
     */
    private function renderRegistrationPage(
        string $token,
        array $errors = [],
        array $old = [],
        bool $success = false,
    ): string {
        $invitation = null;
        $invitationError = null;
        try {
            $invitation = $this->service->preview($token);
            if (!$invitation['creates_account']) {
                $invitationError = 'Ce lien est réservé aux comptes déjà existants.';
            } else {
                $role = Role::findBySlug((string) $invitation['registration_role']);
                $invitation['registration_role_name'] = $role?->getName() ?? (string) $invitation['registration_role'];
            }
        } catch (InvitationException $exception) {
            $invitationError = $exception->getMessage();
        }

        return $this->factory->renderWithLayout('app', 'group-invitation-register', [
            'title' => 'Créer un compte',
            'pageTitle' => 'Créer un compte',
            'csrf_token' => (string) ($this->data['csrf_token'] ?? ''),
            'token' => $token,
            'invitation' => $invitation,
            'invitationError' => $invitationError,
            'errors' => $errors,
            'old' => $old,
            'success' => $success,
            'withscripts' => false,
        ]);
    }

    private function validatedId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('Identifiant invalide.');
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
