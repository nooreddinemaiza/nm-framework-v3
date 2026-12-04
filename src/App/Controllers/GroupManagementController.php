<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Group;
use App\Models\GroupUser;
use App\Models\Notification;
use App\Models\Audience;
use App\Models\GroupJoinRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Settings\PublicRegistrationGroupSettingsService;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReader;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Http\UploadedFile;
use Core\Support\Asset\AssetServer;
use Core\Support\Asset\Exception\AssetForbiddenException;
use Core\Security\CsrfTokenManager;
use Core\Support\Data\Data;
use Core\View\ViewFactory;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class GroupManagementController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
        private readonly PublicRegistrationGroupSettingsService $publicRegistrationGroupSettings,
    ) {}

    public function groupPermissions(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->assertCanPerform($user, 'group.permissions');
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id'],
                ['group_id' => 'required|numeric|min:1']
            );
            $group = $this->findManagedGroup($this->validatedId($body['group_id']), $user);

            return $this->jsonResponse([
                'success' => true,
                'permission_ids' => $group->permissionIds(),
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    public function updateGroupPermissions(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->assertCanPerform($user, 'group.permissions');
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id', 'added', 'removed'],
                [
                    'group_id' => 'required|numeric|min:1',
                    'added' => 'array',
                    'removed' => 'array',
                ]
            );
            $group = $this->findManagedGroup($this->validatedId($body['group_id']), $user);
            $added = $this->validatedPermissionIds($body->has('added') ? $body['added'] : []);
            $removed = $this->validatedPermissionIds($body->has('removed') ? $body['removed'] : []);

            if (array_intersect($added, $removed) !== []) {
                throw new InvalidArgumentException('Une permission ne peut pas être ajoutée et retirée dans la même requête.');
            }
            if (count($added) + count($removed) > 500) {
                throw new InvalidArgumentException('Trop de permissions sont incluses dans cette modification.');
            }

            $currentIds = $group->permissionIds();
            $added = array_values(array_diff($added, $currentIds));
            $removed = array_values(array_intersect($removed, $currentIds));
            if ($added === [] && $removed === []) {
                return $this->jsonResponse([
                    'success' => true,
                    'message' => 'Aucune modification n’était nécessaire.',
                    'result' => ['added' => 0, 'removed' => 0],
                ]);
            }

            $requestedIds = array_values(array_unique([...$added, ...$removed]));
            $permissionModels = Permission::table()->whereIn('id', $requestedIds)->get();
            if (count($permissionModels) !== count($requestedIds)) {
                throw new InvalidArgumentException('La sélection contient une permission inconnue.');
            }

            $permissionById = [];
            foreach ($permissionModels as $permission) {
                $permissionById[(int) $permission->getKey()] = $permission;
            }
            foreach ($added as $permissionId) {
                if (
                    $permissionById[$permissionId]->isSuperAdminOnly()
                    || $permissionById[$permissionId]->isSingleAdminOnly()
                ) {
                    throw new InvalidArgumentException(
                        'Cette permission ne peut pas être accordée à un groupe.'
                    );
                }
            }
            if (!$user->isSuper()) {
                $grantableIds = array_flip($user->effectivePermissions('ids'));
                foreach ($added as $permissionId) {
                    if (!isset($grantableIds[$permissionId])) {
                        throw new InvalidArgumentException(
                            'Vous ne pouvez accorder que les permissions dont vous disposez vous-même.'
                        );
                    }
                }
            }

            Group::table()->transactionOrThrow(function () use ($group, $added, $removed, $permissionById): void {
                foreach ($added as $permissionId) {
                    $group->grantPermission($permissionById[$permissionId]);
                }
                foreach ($removed as $permissionId) {
                    $group->revokePermission($permissionById[$permissionId]);
                }
            });

            return $this->jsonResponse([
                'success' => true,
                'message' => $this->permissionChangeMessage(count($added), count($removed)),
                'result' => ['added' => count($added), 'removed' => count($removed)],
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    public function index(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $filters = $request->only(['q', 'page', 'perPage']);
        $validatedSearch = $this->validatePost(
            data: ['q' => $filters['q'] ?? ''],
            only: ['q'],
            rules: ['q' => 'nullable|string|max:100|no_html'],
            csrf_validate: false,
        );
        $search = trim((string) ($validatedSearch['q'] ?? ''));
        $page = min(100000, max(1, (int) ($filters['page'] ?? 1)));
        $perPage = in_array((int) ($filters['perPage'] ?? 25), [5, 10, 25, 50, 100], true)
            ? (int) ($filters['perPage'] ?? 25)
            : 25;

        $isSuperAdmin = $user->isSuper();
        $query = Group::table('groups as g')
            ->leftJoin('group_user as gu', function ($join) use ($user): void {
                $join->on('gu.group_id', '=', 'g.id')
                    ->where('gu.user_id', '=', (int) $user->getKey())
                    ->where('gu.role_in_group', '=', GroupUser::ROLE_ADMIN);
            })
            ->select(
                'g.id',
                'g.name',
                'g.slug',
                'g.description',
                'g.image',
                'g.owner_id',
                'g.is_private',
                'g.is_leaveable',
                'g.created_at',
                'g.updated_at'
            );

        if (!$isSuperAdmin) {
            $query->where(function ($scope) use ($user): void {
                $scope->where('g.owner_id', '=', (int) $user->getKey())
                    ->orWhereNotNull('gu.user_id');
            });
        }
        if ($search !== '') {
            $query->where(function ($filter) use ($search): void {
                $filter->where('g.name', 'LIKE', '%' . $search . '%')
                    ->orWhere('g.slug', 'LIKE', '%' . $search . '%')
                    ->orWhere('g.description', 'LIKE', '%' . $search . '%');
            });
        }

        $query->orderBy('g.name', 'ASC');
        $paginated = $query->paginate($page, $perPage);
        if ($paginated->currentPage() > $paginated->lastPage()) {
            $paginated = $query->paginate($paginated->lastPage(), $perPage);
        }
        $ownerIds = array_values(array_unique(array_filter(array_map(
            static fn(Group $group): ?int => $group->getAttribute('owner_id') === null
                ? null
                : (int) $group->getAttribute('owner_id'),
            $paginated->items()
        ))));
        $owners = $ownerIds === []
            ? []
            : User::table()->whereIn('id', $ownerIds)->select('id', 'name')->get();
        $ownerNames = [];
        foreach ($owners as $owner) {
            $ownerNames[(int) $owner->getKey()] = (string) $owner->getAttribute('name');
        }
        // Nombre de demandes d'adhésion en attente par groupe (une seule requête)
        $groupIds = array_map(
            static fn(Group $g): int => (int) $g->getKey(),
            $paginated->items()
        );
        $pendingRequestCounts = [];
        if ($groupIds !== []) {
            $counts = GroupJoinRequest::table()
                ->whereIn('group_id', $groupIds)
                ->where('status', '=', GroupJoinRequest::STATUS_PENDING)
                ->select('group_id')
                ->selectRaw('COUNT(*) as aggregate')
                ->groupBy('group_id')
                ->get();
            foreach ($counts as $row) {
                $pendingRequestCounts[(int) $row->getAttribute('group_id')] = (int) $row->getAttribute('aggregate');
            }
        }
        $rows = [];
        foreach ($paginated->items() as $group) {
            /**
             * @var Group $group
             */
            $ownerId = $group->getAttribute('owner_id') === null
                ? null
                : (int) $group->getAttribute('owner_id');
            $rows[] = [
                'id' => (int) $group->getKey(),
                'name' => (string) $group->getAttribute('name'),
                'slug' => (string) $group->getAttribute('slug'),
                'pending_requests' => $pendingRequestCounts[(int) $group->getKey()] ?? 0,
                'description' => (string) ($group->getAttribute('description') ?? ''),
                'owner_id' => $ownerId,
                'owner_name' => $ownerId === null ? '—' : ($ownerNames[$ownerId] ?? 'Compte supprimé'),
                'is_private' => (bool) $group->getAttribute('is_private'),
                'is_leaveable' => (bool) $group->getAttribute('is_leaveable'),
                'image' => $group->getAttribute('image') ?: null,
                'image_url' => "/dashboard/assets/group-image/" . ($group->getAttribute('image') ?? "default.png"),
                'created_at' => $group->getAttribute('created_at'),
            ];
        }

        $pagination = [
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'per_page' => $paginated->perPage(),
        ];
        $assignableLevels = $this->assignableRoleLevels($user);

        if (
            $request->isJson()
            || str_contains($request->header('Accept', '') ?? '', 'application/json')
        ) {
            return $this->jsonResponse(['data' => $rows, 'meta' => $pagination, 'success' => true]);
        }

        $publicRegistrationSettings = $this->publicRegistrationGroupSettings->viewData();

        return $this->renderPage([
            'groups' => $rows,
            'filters' => ['q' => $search, 'perPage' => $perPage],
            'pagination' => $pagination,
            'appRoles' => array_values(array_filter(
                Role::table()->orderBy('level', 'DESC')->get(),
                static fn(Role $role): bool => in_array($role->getLevel(), $assignableLevels, true)
            )),
            'permissions' => Permission::grouped(Permission::list(['id', 'name', 'description'])),
            'reservedPermissionIds' => Permission::groupRestrictedIds(),
            'groupPermissionGrantableIds' => $user->effectivePermissions('ids'),
            'isSuperAdmin' => $isSuperAdmin,
            'canCreate' => $this->canPerform($user, 'group.create'),
            'canEdit' => $this->canPerform($user, 'group.edit'),
            'canDelete' => $this->canPerform($user, 'groups.delete'),
            'canManagePermissions' => $this->canPerform($user, 'group.permissions'),
            'canSetAdmin' => $this->canPerform($user, 'group.setAdmin'),
            'canSetMember' => $this->canPerform($user, 'group.setMember'),
            'canInvite' => $this->canPerform($user, 'group.invite'),
            'canSendNotification' => $this->canPerform($user, 'notifications.send'),
            'canDeleteUsers' => $user->isSuper() || $user->hasPermission('users.delete'),
            'canUpdateImage' => $this->canUpdateImage($user),
            'canManagePublicRegistrationGroup' => $this->canManagePublicRegistrationGroup($user),
            'publicRegistrationSettings' => $publicRegistrationSettings,
            'currentUserId' => (int) $user->getKey(),
            'activeNavTab' => 'groups',
            'showHome' => true,
            'breadcrumbs' => [['label' => 'Gestion des groupes']],
        ]);
    }

    public function savePublicRegistrationGroup(Request $request): Response
    {
        $user = $this->requireUser();
        $this->assertCanManagePublicRegistrationGroup($user);
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id'],
                ['group_id' => 'required|integer|min:0']
            );
            $this->publicRegistrationGroupSettings->save((int) $body['group_id']);

            return $this->jsonResponse([
                'success' => true,
                'message' => 'Le groupe d’inscription publique a été enregistré.',
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        } catch (FailedProcessingException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception->getMessage(),
            ], 500);
        }
    }

    public function members(Request $request): Response
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $groupId = $this->validatedId($request->query('group_id'));
        $group = $this->findManagedGroup($groupId, $user);

        $page = min(100000, max(1, (int) $request->query('page', 1)));
        $roleSlug = trim((string) $request->query('role', 'all'));
        $query = User::table('users as u')
            ->join('group_user as gu', 'gu.user_id', '=', 'u.id')
            ->leftJoin('role_user as ru', 'ru.user_id', '=', 'u.id')
            ->leftJoin('roles as r', 'r.id', '=', 'ru.role_id')
            ->where('gu.group_id', '=', $groupId)
            ->select('u.id', 'u.name', 'u.username', 'gu.role_in_group')
            ->distinct()
            ->orderBy('u.name', 'ASC');
        if ($roleSlug !== '' && $roleSlug !== 'all') {
            $query->where('r.slug', '=', $roleSlug);
        }
        $paginated = $query->paginate($page, 50);
        if ($paginated->currentPage() > $paginated->lastPage()) {
            $paginated = $query->paginate($paginated->lastPage(), 50);
        }
        $rows = [];
        $roleSummaries = $this->roleSummariesForUsers($paginated->items());
        foreach ($paginated->items() as $member) {
            $id = (int) $member->getKey();
            $rows[] = [
                'id' => $id,
                'name' => (string) $member->getAttribute('name'),
                'username' => (string) $member->getAttribute('username'),
                'role' => (string) $member->getAttribute('role_in_group'),
                'app_role' => $roleSummaries[$id] ?? null,
                'is_owner' => $group->ownerId() === $id,
                'is_current_user' => $id === (int) $user->getKey(),
                'can_leave' => $id === (int) $user->getKey() && $group->canLeave($user),
            ];
        }

        return $this->jsonResponse([
            'data' => $rows,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'total' => $paginated->total(),
            ],
            'success' => true,
        ]);
    }

    public function forTickets(Request $request): Response
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $this->register_csrf($this->session);

            $body = $this->validatePost(
                $request->json(),
                [self::TOKEN_NAME, 'name'],
                [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    'name' => 'required|alphanum|max:100|no_sql|no_html',
                ],
                [
                    'name' => 'La recherche',
                ]
            );

            if (!$this->session->isAuthenticated()) {
                return $this->jsonResponse(data: ["sessionExpired" => true]);
            }
            $name = $body['name'];
            $data = Group::where('name', 'LIKE', "%$name%")
                ->orWhere('slug', 'LIKE', "%$name%")
                ->orWhere('description', 'LIKE', "%$name%")
                ->select('id', 'name')
                ->limit(10)
                ->get() ?? [];
            if (!$data) {
                throw new FailedProcessingException("Aucun résultat!");
            }
            return $this->jsonResponse(data: [
                "data" => $data,
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse([
                "errors" => $e->getErrors(),
                "success" => false,
            ]);
        } catch (FailedProcessingException $e) {
            return $this->jsonResponse([
                "errors" => [$e->getMessage()],
                "success" => false,
            ]);
        }
    }

    public function publicGroup(Request $request): Response
    {
        try {
            if (!$request->wantsJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisée est non autorisée pour cette requête !'],
                    "success" => false,
                ]);
            }

            if (!$this->session->isAuthenticated()) {
                return $this->jsonResponse(data: ["sessionExpired" => true]);
            }

            $data = Group::joinableGroups();
            if (!$data) {
                throw new FailedProcessingException("Aucun résultat !");
            }

            $data = array_map(function (Group $group): \stdClass {
                $item = new \stdClass();
                $item->id           = $group->id;
                $item->name         = $group->name;
                $item->slug         = $group->slug;
                $item->description  = $group->description;
                $item->image        = $group->imageUrl();

                // Propriétaire (toujours administrateur)
                $item->owner_id     = $group->ownerId();
                $item->owner_name   = $group->getAttribute('owner_name');

                // Nombre de membres (colonne aliasée par joinableGroups())
                $item->members      = (int) $group->getAttribute('members', 0);

                // Flags utiles côté client pour l'affichage des actions
                $item->is_private   = $group->isPrivate();
                $item->is_leaveable = (bool) $group->getAttribute('is_leaveable', true);
                $item->is_joinable  = (bool) $group->getAttribute('is_joinable', true);

                // Timestamps
                $item->created_at   = $group->getAttribute('created_at');
                $item->updated_at   = $group->getAttribute('updated_at');

                return $item;
            }, $data);

            return $this->jsonResponse(data: [
                "data" => $data,
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse([
                "errors" => $e->getErrors(),
                "success" => false,
            ]);
        } catch (FailedProcessingException $e) {
            return $this->jsonResponse([
                "errors" => [$e->getMessage()],
                "success" => false,
            ]);
        }
    }
    public function adminCandidates(Request $request): Response
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->assertCanPerform($user, 'group.setAdmin');
        $group = $this->findManagedGroup($this->validatedId($request->query('group_id')), $user);
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        if (mb_strlen($search) < 2) {
            return $this->jsonResponse(['data' => [], 'success' => true]);
        }

        $query = User::table('users as u')
            ->select('u.id', 'u.name', 'u.username')
            ->where('u.is_active', '=', 1)
            ->where(function ($filter) use ($search): void {
                $filter->where('u.name', 'LIKE', '%' . $search . '%')
                    ->orWhere('u.username', 'LIKE', '%' . $search . '%');
            })
            ->orderBy('u.name', 'ASC')
            ->limit(100);
        if (!$user->isSuper()) {
            $query->join('group_user as gu', 'gu.user_id', '=', 'u.id')
                ->where('gu.group_id', '=', (int) $group->getKey());
        }
        $candidates = $query->get();
        $roleSummaries = $this->roleSummariesForUsers($candidates);
        $rows = [];
        foreach ($candidates as $candidate) {
            $candidateId = (int) $candidate->getKey();
            $role = $roleSummaries[$candidateId] ?? null;
            if (!$user->isSuper() && ($role['level'] ?? User::MEMBER_LEVEL) < User::ADMIN_LEVEL) {
                continue;
            }
            $rows[] = [
                'id' => $candidateId,
                'name' => (string) $candidate->getAttribute('name'),
                'username' => (string) $candidate->getAttribute('username'),
                'role' => $role,
            ];
        }

        return $this->jsonResponse(['data' => $rows, 'success' => true]);
    }

    public function users(Request $request): Response
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $groupId = $this->validatedId($request->query('group_id'));
        $group = $this->findManagedGroup($groupId, $user);
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        if (mb_strlen($search) < 2) {
            return $this->jsonResponse(['data' => [], 'success' => true]);
        }

        $roleSlug = trim((string) $request->query('role', 'all'));
        $users = User::table('users as u')
            ->leftJoin('group_user as gu', function ($join) use ($groupId): void {
                $join->on('gu.user_id', '=', 'u.id')
                    ->where('gu.group_id', '=', $groupId);
            })
            ->select('u.id', 'u.name', 'u.username')
            ->distinct()
            ->where('u.is_active', '=', 1)
            ->whereNull('gu.id')
            ->where(function ($filter) use ($search): void {
                $filter->where('u.name', 'LIKE', '%' . $search . '%')
                    ->orWhere('u.username', 'LIKE', '%' . $search . '%')
                    ->orWhere('u.email', 'LIKE', '%' . $search . '%');
            })
            ->orderBy('u.name', 'ASC')
            ->limit(100);
        if ($group->getAttribute('created_by') !== null) {
            $users->where('u.id', '!=', (int) $group->getAttribute('created_by'));
        }
        $users = $users
            ->get();

        $roleSummaries = $this->roleSummariesForUsers($users);
        $assignableLevels = $this->assignableRoleLevels($user);
        $rows = [];
        foreach ($users as $candidate) {
            $role = $roleSummaries[(int) $candidate->getKey()] ?? null;
            if (
                $role === null
                || !in_array($role['level'], $assignableLevels, true)
                || ($roleSlug !== '' && $roleSlug !== 'all' && $role['slug'] !== $roleSlug)
            ) {
                continue;
            }
            $rows[] = [
                'id' => (int) $candidate->getKey(),
                'name' => (string) $candidate->getAttribute('name'),
                'username' => (string) $candidate->getAttribute('username'),
                'role' => $role,
            ];
        }
        return $this->jsonResponse([
            'data' => array_slice($rows, 0, 20),
            'success' => true,
        ]);
    }

    public function new(Request $request)
    {
        $user = $this->requireUser();
        try {
            $this->assertCanView($user);

            $body = Data::create($request->isJson() ? $request->json() : $request->all());
            $rules = [
                'name' => 'required|string|max:150|no_html',
                'description' => 'string|max:500|no_html',
            ];
            $body = $this->validatePost(
                $body,
                ['name', 'description', 'is_private', 'is_leaveable', 'is_joinable'],
                $rules
            );

            $this->assertCanPerform($user, 'group.create');

            $name = trim((string) $body['name']);
            $description = trim((string) ($body['description'] ?? ''));
            $isPrivate = (int) filter_var($body['is_private'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $isLeaveable = (int) filter_var($body['is_leaveable'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $group = Group::createWithOwner($user->isSuper() ? null : $user, [
                'name' => $name,
                'description' => $description === '' ? null : $description,
                'created_by' => (int) $user->getKey(),
                'is_private' => $isPrivate,
                'is_leaveable' => $isLeaveable,
            ]);

            $message = $user->isSuper()
                ? 'Le groupe a été créé sans administrateur. Définissez-en un en modifiant les membres du groupe.'
                : 'Le groupe a été créé. Vous en êtes administrateur.';

            return $this->jsonResponse(['success' => true, 'message' => $message]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
        } catch (PDOException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                return $this->jsonResponse([
                    'success' => false,
                    'errors' => 'Un groupe avec ces informations existe déjà.',
                ], 409);
            }
            throw $exception;
        }
    }

    public function update(Request $request)
    {
        $user = $this->requireUser();
        try {
            $this->assertCanView($user);

            $body = Data::create($request->isJson() ? $request->json() : $request->all());
            $id = $this->validatedId($body['id'] ?? null);

            $rules = [
                'id' => 'numeric|min:1',
                'name' => 'string|max:150|no_html',
                'description' => 'string|max:500|no_html',
            ];
            $body = $this->validatePost(
                $body,
                ['id', 'name', 'description', 'is_private', 'is_leaveable', 'is_joinable'],
                $rules
            );

            $this->assertCanPerform($user, 'group.edit');

            $group = $this->findManagedGroup($id, $user);

            // En modification, seuls les champs réellement envoyés sont mis à jour
            // (le front n'envoie que les changements : sinon is_private / description seraient réinitialisés).
            $changes = [];
            if ($body->has('name')) {
                $changes['name'] = trim((string) $body['name']);
            }
            if ($body->has('description')) {
                $description = trim((string) $body['description']);
                $changes['description'] = $description === '' ? null : $description;
            }
            if ($body->has('is_private')) {
                $changes['is_private'] = (int) filter_var($body['is_private'], FILTER_VALIDATE_BOOLEAN);
            }
            if ($body->has('is_leaveable')) {
                $changes['is_leaveable'] = (int) filter_var($body['is_leaveable'], FILTER_VALIDATE_BOOLEAN);
            }
            if ($body->has('is_joinable')) {
                $changes['is_joinable'] = (int) filter_var($body['is_joinable'], FILTER_VALIDATE_BOOLEAN);
            }

            Group::table()->transactionOrThrow(function () use ($group, $changes): void {
                if ($changes !== [] && !$group->update($changes)) {
                    throw new RuntimeException('Le groupe n’a pas pu être modifié.');
                }
            });

            return $this->jsonResponse(['success' => true, 'message' => 'Le groupe a été modifié.']);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
        } catch (PDOException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                return $this->jsonResponse([
                    'success' => false,
                    'errors' => 'Un groupe avec ces informations existe déjà.',
                ], 409);
            }
            throw $exception;
        }
    }

    /**
     * Formate une exception de validation / permissions en réponse JSON 422.
     */
    private function errorResponse(\Throwable $exception)
    {
        return $this->jsonResponse([
            'success' => false,
            'errors' => $exception instanceof InputErrorException
                ? ($exception->getErrors() ?: $exception->getMessage())
                : ($exception instanceof InvalidCredentianlsException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : $exception->getMessage()),
        ], 422);
    }
    public function delete(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->assertCanPerform($user, 'groups.delete');
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id', 'delete_members'],
                ['id' => 'required|numeric|min:1']
            );
            $group = $this->findManagedGroup($this->validatedId($body['id']), $user);
            if ($group->getSlug() === 'default') {
                throw new InvalidArgumentException('Le groupe par défaut est nécessaire aux nouveaux utilisateurs et ne peut pas être supprimé.');
            }
            if ($this->publicRegistrationGroupSettings->isActiveRegistrationGroup((int) $group->getKey())) {
                throw new InvalidArgumentException(
                    'Ce groupe est utilisé par l’inscription publique active. Désactivez-la ou choisissez un autre groupe avant de le supprimer.'
                );
            }
            $deleteMembers = filter_var($body['delete_members'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $members = $deleteMembers
                ? array_values(array_filter(
                    $group->members(),
                    static fn(User $member): bool => (int) $member->getKey() !== (int) $user->getKey()
                ))
                : [];
            if ($deleteMembers) {
                $this->assertCanDeleteGroupMembers($user, $members);
            }
            $imageName = trim((string) $group->getAttribute('image', ''));
            Group::table()->transactionOrThrow(function () use ($group, $deleteMembers, $members): void {
                if ($deleteMembers) {
                    foreach ($members as $member) {
                        if (!$member->deletePermanently()) {
                            throw new RuntimeException('Un compte membre n’a pas pu être supprimé.');
                        }
                    }
                }
                if (!$group->delete(withinTransaction: true)) {
                    throw new RuntimeException('Le groupe n’a pas pu être supprimé.');
                }
            });

            if ($imageName !== '') {
                // Hors transaction : un fichier orphelin est préférable à un groupe sans image supprimé à tort.
                $this->groupFiles()->delete(Group::IMAGE_TYPE, $imageName);
            }

            return $this->jsonResponse([
                'success' => true,
                'message' => $deleteMembers
                    ? 'Le groupe et ses comptes membres ont été supprimés.'
                    : 'Le groupe a été supprimé. Les comptes membres ont été conservés.',
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    public function membership(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id', 'user_id', 'action'],
                [
                    'group_id' => 'required|numeric|min:1',
                    'user_id' => 'required|numeric|min:1',
                    'action' => 'required|in:setAdmin,setMember,removeMember',
                ]
            );
            $action = (string) $body['action'];
            $permission = match ($action) {
                'setAdmin' => 'group.setAdmin',
                default => 'group.setMember',
            };
            $this->assertCanPerform($user, $permission);
            $group = $this->findManagedGroup($this->validatedId($body['group_id']), $user);
            $member = User::find($this->validatedId($body['user_id']));
            if ($member === null) {
                throw new NotFoundHttpException();
            }
            if ($action !== 'removeMember' && !$member->is_active()) {
                throw new InvalidArgumentException('Un compte inactif ne peut pas rejoindre un groupe.');
            }
            if ($group->isOwnedBy($member)) {
                throw new InvalidArgumentException('Le propriétaire conserve toujours le rôle administrateur.');
            }

            if ($action === 'removeMember') {
                if (!$group->hasMember($member)) {
                    throw new InvalidArgumentException('L’utilisateur n’est pas membre de ce groupe.');
                }
                if (!$group->removeMember($member)) {
                    throw new RuntimeException('Le membre n’a pas pu être retiré du groupe.');
                }
                $message = 'Le membre a été retiré du groupe. Son compte et ses autres appartenances sont conservés.';
            } elseif ($action === 'setAdmin') {
                $this->assertCanAssignGroupAdmin($user, $group, (int) $member->getKey());
                if ($group->hasMember($member)) {
                    if (!$group->changeMemberRole($member, GroupUser::ROLE_ADMIN)) {
                        throw new InvalidArgumentException('Le rôle du membre n’a pas pu être modifié.');
                    }
                } else {
                    $group->addMember($member, GroupUser::ROLE_ADMIN);
                }
                $message = 'L’utilisateur est maintenant administrateur du groupe.';
            } else {
                $this->assertCanAssignMember($user, $member);
                if (!$group->hasMember($member)) {
                    $group->addMember($member, GroupUser::ROLE_MEMBER);
                } elseif (!$group->changeMemberRole($member, GroupUser::ROLE_MEMBER)) {
                    throw new InvalidArgumentException('Le rôle du membre n’a pas pu être modifié.');
                }
                $message = 'L’utilisateur est maintenant membre du groupe.';
            }

            return $this->jsonResponse(['success' => true, 'message' => $message]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    public function leave(Request $request)
    {
        $user = $this->requireUser();
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id'],
                ['group_id' => 'required|numeric|min:1']
            );
            $group = Group::find($this->validatedId($body['group_id']));
            if ($group === null || !$group->canLeave($user)) {
                throw new InvalidArgumentException(
                    'Vous ne pouvez pas quitter ce groupe. Seul un membre non propriétaire peut le quitter.'
                );
            }
            if (!$user->leaveGroup($group)) {
                throw new RuntimeException('Impossible de quitter le groupe.');
            }

            return $this->jsonResponse(['success' => true, 'message' => 'Vous avez quitté le groupe.']);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    public function sendGroupNotification(Request $request): Response
    {
        $data = Data::create($request->json());
        try {

            $admin = $this->requireUser();
            $this->assertCanView($admin);
            $this->assertCanPerform($admin, 'notifications.send');
            $this->registerCsrf();

            $rules = [
                'group_id' => 'required|integer|min:1|no_sql|no_html',
                'title' => 'required|string|max:150|min:5|no_html',
                'message' => 'required|string|min:10|max:5000|no_html',
                'type' => 'required|in:success,alert,info,danger,warning,default,pending,system|no_sql|no_html',
                'url' => 'nullable|url|min:5|no_sql|no_html',
            ];
            $body = $this->validatePost(
                data: $data,
                only: ['group_id', 'message', 'title', 'type', 'url'],
                rules: $rules,
                labels: [
                    'group_id' => 'Groupe ',
                    'message' => 'Le corps',
                    'title' => 'Le titre',
                ]
            );
            if ($body['type'] === 'system' && $admin->highestRoleLevel() !== User::SUPER_LEVEL) {
                throw new GateException('Vous n’êtes pas autorisé à utiliser ce type de notification.');
            }

            $group = $this->findManagedGroup($this->validatedId($body['group_id']), $admin);
            $notification = Notification::send(
                trim((string) $body['type']),
                [
                    'title' => trim((string) $body['title']),
                    'message' => trim((string) $body['message']),
                    'url' => trim((string) ($body['url'] ?? '')),
                ],
                [Audience::group($group)],
                (int) $admin->getKey(),
            );

            return $this->jsonResponse([
                'success' => true,
                'message' => 'La notification a été envoyée aux membres du groupe.',
                'recipients' => count($notification->resolveUserIds()),
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = [
                "success" => false,
            ];
            $errors['errors'] = $e->getErrors() ? $e->getErrors() : $e->getMessage();
            return $this->jsonResponse(
                $errors
            );
        }
    }

    /**
     * Ajoute ou remplace l'image du groupe (fichier "group{id}.{ext}").
     * Permissions requises : groups.update ET groups.image_update.
     */
    public function updateImage(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->registerCsrf();

        try {
            $this->assertCanUpdateImageOrFail($user);

            $files = $request->files;
            if (!$files->has('avatar')) {
                throw new InvalidArgumentException('Pas de fichier à traiter !');
            }
            $upload = $files->get('avatar');
            if (is_array($upload) || !$upload instanceof UploadedFile) {
                throw new InvalidArgumentException('Une seule image est acceptée.');
            }

            $body = $this->validatePost(
                $request->all(),
                ['group_id'],
                ['group_id' => 'required|numeric|min:1']
            );
            $group = $this->findManagedGroup($this->validatedId($body['group_id']), $user);

            $filesInterface = $this->groupFiles();
            $assetServer = new AssetServer($filesInterface, app()->get(FileReader::class));

            // Nom sans extension : AssetServer ajoute celle du contenu réel détecté (jpg, png, gif, webp).
            $info = $assetServer->storeImage($upload, Group::IMAGE_TYPE, 'group' . $group->getKey());
            $stored = (string) $info['stored_name'];
            $previous = trim((string) $group->getAttribute('image', ''));

            if (!$group->update(['image' => $stored])) {
                if ($previous !== $stored) {
                    $filesInterface->delete(Group::IMAGE_TYPE, $stored);
                }
                throw new RuntimeException('L’image n’a pas pu être enregistrée.');
            }
            if ($previous !== '' && $previous !== $stored) {
                $filesInterface->delete(Group::IMAGE_TYPE, $previous);
            }

            return $this->jsonResponse([
                'success' => true,
                'message' => 'Image du groupe enregistrée.',
                'image' => $stored,
                'image_url' => Group::IMAGE_URL_BASE . '/' . rawurlencode($stored) . '?v=' . time(),
            ]);
        } catch (AssetForbiddenException $exception) {
            return $this->jsonResponse(['success' => false, 'errors' => $exception->getMessage()], 422);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    public function deleteImage(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->registerCsrf();

        try {
            $this->assertCanUpdateImageOrFail($user);
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id'],
                ['group_id' => 'required|numeric|min:1']
            );
            $group = $this->findManagedGroup($this->validatedId($body['group_id']), $user);
            $image = trim((string) $group->getAttribute('image', ''));
            if ($image === '') {
                throw new InvalidArgumentException('Ce groupe n’a pas d’image.');
            }
            if (!$group->update(['image' => null])) {
                throw new RuntimeException('L’image n’a pas pu être retirée.');
            }
            $this->groupFiles()->delete(Group::IMAGE_TYPE, $image);

            return $this->jsonResponse(['success' => true, 'message' => 'Image du groupe retirée.']);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    /**
     * Transfère la propriété du groupe : réservé au propriétaire actuel et au super-admin.
     * Le nouveau propriétaire doit être un membre actif de niveau administrateur ou supérieur
     * (sauf pour le super-admin). L'ancien propriétaire reste membre ordinaire.
     */
    public function transferOwnership(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['group_id', 'user_id'],
                [
                    'group_id' => 'required|numeric|min:1',
                    'user_id' => 'required|numeric|min:1',
                ]
            );
            $group = $this->findManagedGroup($this->validatedId($body['group_id']), $user);
            $isSuperAdmin = $user->isSuper();
            if (!$isSuperAdmin && !$group->isOwnedBy($user)) {
                throw new InvalidArgumentException('Seul le propriétaire du groupe peut transférer sa propriété.');
            }

            $target = User::find($this->validatedId($body['user_id']));
            if ($target === null || !$target->is_active()) {
                throw new InvalidArgumentException('Choisissez un compte actif.');
            }
            if ($group->isOwnedBy($target)) {
                throw new InvalidArgumentException('Cet utilisateur est déjà propriétaire du groupe.');
            }
            if (!$group->hasMember($target)) {
                throw new InvalidArgumentException('Le nouveau propriétaire doit être membre du groupe.');
            }
            if (!$isSuperAdmin && $target->highestRoleLevel() < User::ADMIN_LEVEL) {
                throw new InvalidArgumentException(
                    'Le nouveau propriétaire doit avoir le rôle administrateur ou supérieur.'
                );
            }

            Group::table()->transactionOrThrow(function () use ($group, $target): void {
                if (!$group->transferOwnership($target, true)) {
                    throw new RuntimeException('La propriété n’a pas pu être transférée.');
                }
            });

            return $this->jsonResponse([
                'success' => true,
                'message' => 'La propriété du groupe a été transférée à ' . (string) $target->getAttribute('name') . '.',
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 422);
        }
    }

    private function canUpdateImage(User $user): bool
    {
        return $user->isSuper()
            || $user->hasAllPermissions(['groups.update', 'groups.image_update']);
    }

    private function assertCanUpdateImageOrFail(User $user): void
    {
        if (!$this->canUpdateImage($user)) {
            throw new InvalidArgumentException('Vous n’êtes pas autorisé à effectuer cette action.');
        }
    }

    private function groupFiles(): FileInterface
    {
        /** @var FileInterface $files */
        $files = app()->get(FileInterface::class);
        $files->setPath(Group::IMAGE_TYPE, 'storage/images/group');

        return $files;
    }

    private function renderPage(array $data)
    {
        $user = $this->requireUser();
        $csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
        $permissions = $user->effectivePermissions('string');
        $messages = $this->session->getFlashMessages('message');
        $variants = $this->session->getFlashMessages('variant');
        $this->session->removeFlash();

        return $this->factory->renderWithLayout('app', 'dashboard', array_merge([
            'title' => 'Gestion des groupes',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $permissions,
            'errors' => [],
            'messages' => $messages,
            'variant' => $variants,
            'content_name' => 'dashboard.group-management',
        ], $data));
    }

    private function assertCanView(User $user): void
    {
        if (
            !$user->isSuper()
            && (
                $user->highestRoleLevel() < User::MODERATOR_LEVEL
                || (
                    !$user->hasPermission('group.management')
                    && !$user->hasPermission(Permission::SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP)
                )
            )
        ) {
            throw new GateException();
        }
    }

    private function canManagePublicRegistrationGroup(User $user): bool
    {
        return $user->isSuper()
            || $user->hasPermission(Permission::SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP);
    }

    private function assertCanManagePublicRegistrationGroup(User $user): void
    {
        if (!$this->canManagePublicRegistrationGroup($user)) {
            throw new GateException();
        }
    }

    private function assertCanPerform(User $user, string $permission): void
    {
        $allowed = $permission === 'group.create'
            ? $user->hasPermission('group.management')
            : $user->hasPermission($permission);
        if (
            !$user->isSuper()
            && (
                $user->highestRoleLevel() < User::MODERATOR_LEVEL
                || !$user->hasPermission('group.management')
                || !$allowed
            )
        ) {
            throw new GateException();
        }
    }

    private function canPerform(User $user, string $permission): bool
    {
        $allowed = $permission === 'group.create'
            ? $user->hasPermission('group.management')
            : $user->hasPermission($permission);

        return $user->isSuper()
            || (
                $user->highestRoleLevel() >= User::MODERATOR_LEVEL
                && $user->hasPermission('group.management')
                && $allowed
            );
    }

    private function findManagedGroup(int $groupId, User $user): Group
    {
        $group = Group::find($groupId);
        if (
            $group === null
            || (
                !$user->isSuper()
                && (
                    !$group->isAdmin($user)
                    || $user->highestRoleLevel() < $group->administratorLevel()
                )
            )
        ) {
            throw new NotFoundHttpException();
        }

        return $group;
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

    private function validatedId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('L’identifiant demandé est invalide.');
        }

        return $id;
    }

    /**
     * @return list<int>
     */
    private function validatedPermissionIds(mixed $ids): array
    {
        if (!is_array($ids)) {
            throw new InvalidArgumentException('La liste de permissions est invalide.');
        }

        return array_values(array_unique(array_map(
            fn(mixed $id): int => $this->validatedId($id),
            $ids
        )));
    }

    private function permissionChangeMessage(int $added, int $removed): string
    {
        $parts = [];
        if ($added > 0) {
            $parts[] = $added . ' permission' . ($added === 1 ? ' accordée' : 's accordées');
        }
        if ($removed > 0) {
            $parts[] = $removed . ' permission' . ($removed === 1 ? ' retirée' : 's retirées');
        }

        return implode(' et ', $parts) . ' au groupe.';
    }

    /**
     * @return list<int>
     */
    private function assignableRoleLevels(User $user): array
    {
        if ($user->isSuper()) {
            return array_values(array_unique(array_map(
                static fn(Role $role): int => $role->getLevel(),
                Role::all()
            )));
        }

        $level = $user->highestRoleLevel();
        $levels = array_values(array_unique(array_map(
            static fn(Role $role): int => $role->getLevel(),
            Role::all()
        )));
        sort($levels);

        $allowed = array_values(array_filter($levels, static fn(int $candidate): bool => $candidate <= $level));
        foreach ($levels as $candidate) {
            if ($candidate > $level && $candidate < User::SUPER_LEVEL) {
                $allowed[] = $candidate;
                break;
            }
        }

        return $allowed === [] ? [$level] : array_values(array_unique($allowed));
    }

    private function assertCanAssignMember(User $actor, User $target): void
    {
        if (
            !$actor->isSuper()
            && !in_array($target->highestRoleLevel(), $this->assignableRoleLevels($actor), true)
        ) {
            throw new InvalidArgumentException(
                'Vous ne pouvez ajouter que des membres de votre niveau ou d’un niveau inférieur, ainsi que le niveau immédiatement supérieur.'
            );
        }
    }

    private function assertCanAssignGroupAdmin(User $actor, Group $group, int $targetId): void
    {
        $this->assertCanPerform($actor, 'group.setAdmin');
        $target = User::find($targetId);
        if ($target === null || !$target->is_active()) {
            throw new InvalidArgumentException('Choisissez un compte actif pour administrer le groupe.');
        }
        if (
            !$actor->isSuper()
            && (
                !$group->hasMember($target)
                || $target->highestRoleLevel() < User::ADMIN_LEVEL
            )
        ) {
            throw new InvalidArgumentException(
                'Vous ne pouvez transférer l’administration qu’à un membre du groupe ayant le rôle administrateur ou supérieur.'
            );
        }
    }

    /**
     * @param list<User> $members
     */
    private function assertCanDeleteGroupMembers(User $actor, array $members): void
    {
        if (!$actor->isSuper() && !$actor->hasPermission('users.delete')) {
            throw new NotFoundHttpException();
        }
        foreach ($members as $member) {
            if ((int) $member->getKey() === (int) $actor->getKey()) {
                continue;
            }
            if ($member->highestRoleLevel() >= $actor->highestRoleLevel()) {
                throw new InvalidArgumentException(
                    'Vous ne pouvez pas supprimer un compte ayant un niveau égal ou supérieur au vôtre.'
                );
            }
        }
    }

    /**
     * @param list<User> $users
     * @return array<int, array{name: string, slug: string, level: int}>
     */
    private function roleSummariesForUsers(array $users): array
    {
        $userIds = array_values(array_unique(array_map(
            static fn(User $user): int => (int) $user->getKey(),
            $users
        )));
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
            $userId = (int) $role->getAttribute('user_id');
            if (!isset($summaries[$userId])) {
                $summaries[$userId] = [
                    'name' => (string) $role->getAttribute('name'),
                    'slug' => (string) $role->getAttribute('slug'),
                    'level' => (int) $role->getAttribute('level'),
                ];
            }
        }

        return $summaries;
    }

    private function registerCsrf(): void
    {
        $this->csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
    }
}
