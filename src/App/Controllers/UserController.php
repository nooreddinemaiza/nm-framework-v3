<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Events\UserCreated;
use App\Models\Activity;
use App\Models\Audience;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserSession;
use App\Models\UserStats;
use App\Services\Settings\PublicRegistrationGroupSettingsService;
use Core\Debug\Debug;
use Core\Events\EventDispatcher;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Security\Hasher;
use Core\Support\Data\Data;
use Core\Support\Str;
use Core\View\ViewFactory;
use Core\Support\Date as SupportDate;

/**
 * Gère les utilisateurs
 */
final class UserController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
        private readonly Hasher $hasher,
        private readonly EventDispatcher $eventDispatcher,
        private readonly PublicRegistrationGroupSettingsService $publicRegistrationSettings,
    ) {}
    public function view(Request $request): Response
    {
        $this->register_csrf($this->session);
        $user = $this->user(true);
        $validatedSearch = $this->validatePost(
            data: ['q' => $request->query('q', '')],
            only: ['q'],
            rules: ['q' => 'nullable|string|max:100|no_html'],
            csrf_validate: false,
        );
        $initialSearch = trim((string) ($validatedSearch['q'] ?? ''));
        $permissions = $this->listPermissions();
        $admin_permissions = $this->getPermissions($user);
        $admin_highLevel = $user->highestRoleLevel();
        $authorized_roles = $this->authorized_roles($admin_highLevel, 'array');
        $groupManagementGroups = $this->canViewUserGroups($user)
            ? $this->manageableGroups($user)
            : [];
        $publicRegistration = $this->publicRegistrationSettings->viewData();
        $this->data = array_merge([
            self::TOKEN_NAME => $this->csrfManager->generateToken(),
            'errors' => [],
            'permissions' => $permissions,
            'reserved_permission_ids' => Permission::superAdminOnlyIds(),
            'single_admin_permission_ids' => Permission::singleAdminOnlyIds(),
            'admin_permissions' => $admin_permissions,
            'authorized_roles' => $authorized_roles,
            'group_management_groups' => array_map(
                static fn(Group $group): array => [
                    'value' => (int) $group->getKey(),
                    'label' => $group->getName(),
                ],
                $groupManagementGroups
            ),
            'can_view_user_groups' => $this->canViewUserGroups($user),
            'can_edit_user_groups' => $this->canEditUserGroups($user),
            'can_manage_public_registration' => $user->isSuper(),
            'can_manage_public_registration_group' => $user->isSuper()
                || $user->hasPermission(Permission::SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP),
            'public_registration_settings' => $publicRegistration,
            'initial_search' => $initialSearch,
            'title' => 'Tableau de bord',
            'user' => $user,
            'content_name' => "dashboard.users",
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'showHome' => true,
            'homeLabel' => false,
            'breadcrumbs' => [['label' => 'Gestion des utilisateurs']],
            'activeNavTab' => 'users-list',
            'activeTab' => 0,
            'messages' => $this->session->getFlashMessages("message"),
            'variant' => $this->session->getFlashMessages("variant"),
        ], $this->data);
        $this->session->removeFlash();
        return new Response($this->factory->renderWithLayout('app', 'dashboard', $this->data));
    }

    public function savePublicRegistration(Request $request): Response
    {
        $user = $this->user(true);
        $canManageGroup = $user->isSuper()
            || $user->hasPermission(Permission::SINGLE_ADMIN_PUBLIC_REGISTRATION_GROUP);
        if (!$canManageGroup) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => 'Vous ne pouvez pas modifier les paramètres d’inscription publique.',
            ], 403);
        }

        $submitted = $request->isJson() ? $request->json() : $request->request->all();
        if (!$user->isSuper() && array_key_exists('enabled', $submitted)) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => 'Seul le super-administrateur peut activer ou désactiver l’inscription publique.',
            ], 403);
        }

        try {
            $rules = ['group_id' => 'required|integer|min:0'];
            if (array_key_exists('enabled', $submitted)) {
                $rules['enabled'] = 'required|in:0,1';
            }
            $validated = $this->validatePost(
                $submitted,
                ['group_id', 'enabled'],
                $rules,
                csrf_validate: false,
            );
            $groupId = (int) $validated['group_id'];
            $enabled = null;
            if ($validated->has('enabled')) {
                $enabled = (string) $validated['enabled'] === '1';
                $this->publicRegistrationSettings->saveConfiguration($groupId, $enabled);
            } else {
                $this->publicRegistrationSettings->save($groupId);
            }

            $responseData = ['group_id' => $groupId];
            if ($enabled !== null) {
                $responseData['enabled'] = $enabled;
            }
            return $this->jsonResponse([
                'success' => true,
                'message' => 'Les paramètres d’inscription publique ont été enregistrés.',
                'data' => $responseData,
            ]);
        } catch (InputErrorException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception->getErrors() ?: $exception->getMessage(),
            ], 422);
        } catch (InvalidCredentianlsException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception->getErrors() ?: $exception->getMessage(),
            ], 422);
        } catch (FailedProcessingException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception->getMessage(),
            ], 500);
        }
    }
    private function getPermissions(User $user)
    {
        return $user->effectivePermissions('string');
    }
    private function listPermissions()
    {
        $list = Permission::list(["id", "name", "description"]);
        $list = Permission::grouped($list);
        return $list;
    }
    public function effectivePermissions(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!$admin->hasPermission('permissions.manage')) {
                throw new GateException;
            }
            $rules = [
                'id' => 'required|numeric|min:1',
            ];
            $data = $this->validatePost(
                data: $data,
                only: ['id'],
                rules: $rules
            );
            $baseUser = User::find($data['id']);
            if (!$baseUser || !$baseUser instanceof User) {
                throw new FailedProcessingException('Compte introuvable!');
            }

            if ($admin->highestRoleLevel() <= $baseUser->highestRoleLevel()) {
                throw new GateException("Vous n’êtes pas autorisé à gérer les permissions de cet utilisateur.");
            }

            $list = $baseUser->effectivePermissions('ids');
            if (!$list) {
                throw new FailedProcessingException('Impossible de lister les permissions de le compte');
            }
            return $this->jsonResponse(
                [
                    "success" => true,
                    "permissions" => $list,
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = [
                "success" => false,
            ];
            $errors['errors'] = !empty($e->getErrors()) ? $e->getErrors() : $e->getMessage();
            return $this->jsonResponse(
                $errors
            );
        }
    }
    public function editPermissions(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!$admin->hasPermission('permissions.manage')) {
                throw new GateException;
            }
            $rules = [
                'id' => 'required|numeric|min:1',
                'added' => 'array',
                'removed' => 'array',
            ];
            $data = $this->validatePost(
                data: $data,
                only: ['id', 'added', 'removed'],
                rules: $rules
            );
            $baseUser = User::find($data['id']);
            if (!$baseUser || !$baseUser instanceof User) {
                throw new FailedProcessingException('Compte introuvable!');
            }

            if ($admin->highestRoleLevel() <= $baseUser->highestRoleLevel()) {
                throw new GateException("Vous n’êtes pas autorisé à gérer les permissions de cet utilisateur.");
            }

            $addedPermissions = [];
            if ($data->has('added')) {
                foreach ($data['added'] as $id) {
                    $permission = Permission::find($id);
                    if ($permission === null) {
                        continue;
                    }
                    if ($permission->isSuperAdminOnly() && !$baseUser->isSuper()) {
                        throw new GateException(
                            'Les permissions réservées au super-administrateur ne peuvent pas être accordées directement.'
                        );
                    }
                    if (
                        $permission->isSingleAdminOnly()
                        && ($baseUser->isSuper() || $baseUser->highestRoleLevel() < User::ADMIN_LEVEL)
                    ) {
                        throw new GateException(
                            'Cette permission ne peut être accordée qu’à un compte administrateur non super-admin.'
                        );
                    }
                    $addedPermissions[] = $permission;
                }
            }

            $addedCount = 0;
            $removedCount = 0;

            foreach ($addedPermissions as $permission) {
                if ($permission->grantToUser($baseUser, false)) {
                    $addedCount++;
                } elseif ($permission->isSingleAdminOnly()) {
                    throw new GateException(
                        'Cette permission est déjà accordée à un autre administrateur. Retirez-la avant de la réattribuer.'
                    );
                }
            }

            if ($data->has('removed')) {
                foreach ($data['removed'] as $id) {
                    $permission = Permission::find($id);
                    if ($permission && $permission->denyToUser($baseUser->getKey())) {
                        $removedCount++;
                    }
                }
            }
            if ($addedCount > 0 || $removedCount > 0) {
                $baseUser->forgetAuthorizationCache();
            }
            if ($addedCount === 0 && $removedCount === 0) {
                throw new FailedProcessingException(
                    'Impossible d\'enregistrer les changements, réessayez plus tard!'
                );
            }

            $parts = [];
            if ($addedCount > 0) {
                $parts[] = $addedCount . ' permission' . ($addedCount > 1 ? 's accordées' : ' accordée');
            }
            if ($removedCount > 0) {
                $parts[] = $removedCount . ' permission' . ($removedCount > 1 ? 's révoquées' : ' révoquée');
            }
            $message = implode(' et ', $parts) . '.';

            $variant = match (true) {
                $addedCount > 0 && $removedCount > 0 => 'info',
                $addedCount > 0 => 'success',
                default => 'warning',
            };

            return $this->jsonResponse([
                'success' => true,
                'variant' => $variant,
                'message' => $message,
                'result' => [
                    'added' => $addedCount,
                    'removed' => $removedCount,
                ],
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = ['success' => false];
            $errors['errors'] = !empty($e->getErrors()) ? $e->getErrors() : $e->getMessage();
            return $this->jsonResponse($errors);
        }
    }
    public function list(Request $request): Response
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!$admin->hasPermission('users.view')) {
                throw new GateException;
            }

            if (!$this->session->isAuthenticated()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            $types = $this->authorized_roles($admin->highestRoleLevel());
            $body = $this->validatePost(
                $request->json(),
                ['page', 'per_page', 'search', 'online', 'date_from', 'date_to', 'sort_by', 'sort_dir', 'status', 'role', 'group_id'],
                [
                    'page' => 'nullable|integer|min:1',
                    'per_page' => 'nullable|integer|min:1|max:100',
                    'search' => 'nullable|string|max:100|no_sql|no_html',
                    'date_from' => 'nullable|date',
                    'date_to' => 'nullable|date',
                    'sort_by' => "required|in:last_activity,id,name|default:last_activity",
                    'sort_dir' => 'nullable|in:asc,desc',
                    'status' => "nullable|in:all,actif,inactif",
                    'online' => "nullable|in:all,connected,disconnected",
                    'role' => "nullable|in:all,{$types}",
                    'group_id' => 'nullable|integer|min:0',
                ],
                [
                    'per_page' => 'Nombre de ligne par page',
                    'search' => 'La recherche',
                    'date_from' => 'Date de début',
                    'date_to' => 'Date de fin',
                    'sort_by' => 'L\'élément d\'ordre ',
                    'sort_dir' => 'La direction d\'ordre',
                    'status' => "Regroupement par status",
                    'role' => "Regroupement par rôle",
                ],
                noEmpty: true
            );
            if ($body->has('status'))
                $body['status'] = match ($body['status']) {
                    'actif' => true,
                    'inactif' => false,
                    default => '',
                };

            $body['online'] = match ($body['online'] ?? 'all') {
                'connected' => true,
                'disconnected' => false,
                default => null,
            };

            $groupId = (int) ($body['group_id'] ?? 0);
            if ($groupId > 0 && (!$this->canViewUserGroups($admin) || !$this->isGroupManageable($admin, $groupId))) {
                throw new InputErrorException(errors: ['Vous ne pouvez pas filtrer par ce groupe.']);
            }
            if ($groupId > 0) {
                $body['group_id'] = $groupId;
            }
            $paginated = User::paginate($body, $admin->getKey());

            if (!$paginated->items()) {
                throw new InputErrorException(
                    errors: [
                        "Aucun résultat est trouvé!"
                    ]
                );
            }
            $threshold = time() - User::ONLINE_WINDOW_MINUTES * 60;

            $users = array_map(function ($item) use ($threshold) {
                $seen = $item->last_seen_at ? strtotime((string) $item->last_seen_at) : null;
                $cut = $item->force_logout_at ? strtotime((string) $item->force_logout_at) : null;

                // En ligne = activité récente ET pas de déconnexion forcée postérieure.
                $item->is_online = $seen !== null && $seen >= $threshold && ($cut === null || $cut < $seen);

                unset($item->last_seen_at, $item->force_logout_at);

                $item->profile_image = "/dashboard/assets/profile-image/" . ($item->profile_image ?? "default.png");
                $item->last_activity = $item->last_activity ? SupportDate::diffForHumans($item->last_activity) : "-";
                return $item;
            }, $paginated->items());

            return $this->jsonResponse(data: [
                "data" => $users,
                "meta" => [
                    "total" => $paginated->total(),
                    "per_page" => $paginated->perPage(),
                    "current_page" => $paginated->currentPage(),
                    "last_page" => $paginated->lastPage(),
                ],
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                    "data" => [],
                    "meta" => [],
                ]
            );
        }
    }

    public function userGroups(Request $request): Response
    {
        try {
            $admin = app()->user();
            if (!$admin instanceof User || !$this->canViewUserGroups($admin)) {
                throw new GateException;
            }
            $body = $this->validatePost(
                $request->json(),
                ['user_id'],
                ['user_id' => 'required|numeric|min:1']
            );
            $target = User::find((int) $body['user_id']);
            if (!$target instanceof User || (!$admin->isSuper() && !$admin->outranks($target))) {
                throw new GateException('Vous n’êtes pas autorisé à consulter les groupes de cet utilisateur.');
            }

            $groups = $this->manageableGroups($admin);
            $groupIds = array_map(static fn(Group $group): int => (int) $group->getKey(), $groups);
            $memberships = [];
            if ($groupIds !== []) {
                foreach (
                    GroupUser::table()
                        ->where('user_id', '=', (int) $target->getKey())
                        ->whereIn('group_id', $groupIds)
                        ->select('group_id', 'role_in_group')
                        ->get() as $membership
                ) {
                    $memberships[(int) $membership->getAttribute('group_id')] = (string) $membership->getAttribute('role_in_group');
                }
            }

            return $this->jsonResponse([
                'success' => true,
                'data' => array_map(function (Group $group) use ($admin, $target, $memberships): array {
                    $groupId = (int) $group->getKey();
                    $role = $memberships[$groupId] ?? 'none';
                    $isOwner = $group->isOwnedBy($target);
                    return [
                        'id' => $groupId,
                        'name' => $group->getName(),
                        'role' => $isOwner ? GroupUser::ROLE_ADMIN : $role,
                        'is_owner' => $isOwner,
                        'can_edit' => !$isOwner && ($admin->isSuper() || $admin->hasPermission('group.setMember')),
                        'can_assign_admin' => !$isOwner
                            && ($admin->isSuper() || $admin->hasPermission('group.setAdmin'))
                            && ($admin->isSuper() || $role !== 'none')
                            && ($admin->isSuper() || $target->highestRoleLevel() >= User::ADMIN_LEVEL),
                    ];
                }, $groups),
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | GateException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception instanceof InputErrorException
                    ? ($exception->getErrors() ?: $exception->getMessage())
                    : ($exception instanceof InvalidCredentianlsException
                        ? ($exception->getErrors() ?: $exception->getMessage())
                        : $exception->getMessage()),
            ], 403);
        }
    }

    public function updateUserGroup(Request $request): Response
    {
        try {
            $admin = app()->user();
            if (!$admin instanceof User || !$this->canEditUserGroups($admin)) {
                throw new GateException;
            }
            $body = $this->validatePost(
                $request->json(),
                ['user_id', 'group_id', 'role'],
                [
                    'user_id' => 'required|numeric|min:1',
                    'group_id' => 'required|numeric|min:1',
                    'role' => 'required|in:none,member,admin',
                ]
            );
            $target = User::find((int) $body['user_id']);
            $group = Group::find((int) $body['group_id']);
            if (
                !$target instanceof User
                || (!$admin->isSuper() && !$admin->outranks($target))
                || !$group instanceof Group
                || !$this->isGroupManageable($admin, (int) $body['group_id'])
            ) {
                throw new GateException('Vous n’êtes pas autorisé à modifier cette appartenance.');
            }

            $desiredRole = (string) $body['role'];
            $membership = $group->membership($target);
            if ($group->isOwnedBy($target)) {
                throw new InputErrorException(errors: ['Le propriétaire du groupe ne peut pas être modifié depuis cette fenêtre.']);
            }
            if ($desiredRole === 'admin' && !$admin->isSuper() && !$admin->hasPermission('group.setAdmin')) {
                throw new GateException;
            }
            if ($desiredRole !== 'none' && !$admin->isSuper() && !$this->canAssignGroupMember($admin, $target)) {
                throw new InputErrorException(errors: ['Le rôle global de cet utilisateur ne permet pas de l’ajouter à ce groupe.']);
            }
            if ($desiredRole === 'admin' && !$admin->isSuper()) {
                if ($membership === null || $target->highestRoleLevel() < User::ADMIN_LEVEL) {
                    throw new InputErrorException(errors: ['Ajoutez d’abord cet utilisateur comme membre ; un administrateur de groupe doit avoir le rôle global administrateur ou supérieur.']);
                }
            }

            Group::table()->transactionOrThrow(function () use ($group, $target, $membership, $desiredRole): void {
                if ($desiredRole === 'none') {
                    if ($membership !== null && !$group->removeMember($target)) {
                        throw new FailedProcessingException('Impossible de retirer cet utilisateur du groupe.');
                    }
                    return;
                }

                if ($membership === null) {
                    $group->addMember($target, $desiredRole);
                    return;
                }
                if (!$group->changeMemberRole($target, $desiredRole)) {
                    throw new FailedProcessingException('Impossible de modifier le rôle de cet utilisateur dans le groupe.');
                }
            });

            return $this->jsonResponse([
                'success' => true,
                'message' => $desiredRole === 'none'
                    ? 'L’utilisateur a été retiré du groupe.'
                    : 'L’appartenance au groupe a été mise à jour.',
                'role' => $desiredRole,
                'can_assign_admin' => $desiredRole !== 'none'
                    && ($admin->isSuper() || $admin->hasPermission('group.setAdmin'))
                    && ($admin->isSuper() || $target->highestRoleLevel() >= User::ADMIN_LEVEL),
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $exception) {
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

    public function add(Request $request): Response
    {
        $data = Data::create($request->isJson()
            ? $request->json()
            : $request->only(['email', 'name', 'password', 'type', 'group_id'])->toArray());
        try {
            $invalid_usernames = "admin,administrateur,administrator,root,superuser,webmaster,moderator,manager,director,ceo,cto,cfo,president,owner,founder,developer,support,helpdesk,info,contact";
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!$admin->hasPermission('users.create')) {
                throw new GateException;
            }
            $types = $this->authorized_roles($admin->highestRoleLevel());
            $rules = [
                'email' => 'required|min:10|max:120|email|no_sql|no_html',
                'name' => "required|min:6|max:120|not_in:{$invalid_usernames}|no_sql|no_html",
                'password' => 'required|min:8|no_sql|no_html',
                'type' => "required|in:{$types}|no_sql|no_html",
                'group_id' => 'nullable|integer|min:1',
            ];
            $data = $this->validatePost(data: $data, rules: $rules);
            $selectedGroupId = trim((string) ($data['group_id'] ?? '')) !== ''
                ? (int) $data['group_id']
                : null;
            if ($selectedGroupId !== null && (!$this->canEditUserGroups($admin) || !$this->isGroupManageable($admin, $selectedGroupId))) {
                throw new InputErrorException(errors: ['group_id' => ['Vous ne pouvez pas ajouter un utilisateur à ce groupe.']]);
            }

            User::table()->transactionOrThrow(function () use ($data, $request, $admin, $selectedGroupId) {
                if (User::alreadyExists($data['email'], 'email')) {
                    throw new FailedProcessingException(errors: ['email' => 'Adresse email déjà utilisée!']);
                }
                $data['username'] = Str::removeAccents(Str::toSeparator($data['name']));

                while (User::alreadyExists($data['username'], 'username')) {
                    $data['username'] = ("$data[type]_")
                        . $data['username'];
                    $data['username'] .=
                        "_"
                        . Str::random(rand(1, 5));
                }
                $data["username"] = strtolower($data['username']);

                $data['password'] = $this->hasher->hash($data['password']);

                $user = User::make($data->except(["type", "group_id"])->toArray());
                if (!$user->save()) {
                    throw new FailedProcessingException('Impossible de créer le compte');
                }

                $role = Role::getIdBySlug($data['type']);
                if (!$role instanceof Role || !$role->assignTo($user->getKey())) {
                    throw new FailedProcessingException("Impossible d'assigner les rôles au compte!");
                }
                if (!$user->isSuper()) {
                    if ($selectedGroupId !== null) {
                        if (!$admin->isSuper() && !$this->canAssignGroupMember($admin, $user)) {
                            throw new InputErrorException(errors: [
                                'group_id' => ['Le rôle global de ce nouvel utilisateur ne permet pas de l’ajouter au groupe sélectionné.'],
                            ]);
                        }
                        $group = Group::find($selectedGroupId);
                        if (!$group instanceof Group) {
                            throw new FailedProcessingException('Le groupe sélectionné est introuvable.');
                        }
                    } else {
                        $group = Group::findBySlug('default');
                        if (!$group instanceof Group) {
                            throw new FailedProcessingException('Le groupe par défaut est introuvable. Relancez les seeders de l’installation.');
                        }
                    }
                    $group->addMember($user, GroupUser::ROLE_MEMBER);
                }
                $this->eventDispatcher->dispatch(new UserCreated($user));
            });
            if ($request->isJson()) {
                return $this->jsonResponse([
                    'success' => true,
                    'message' => 'Compte utilisateur créé avec succès.',
                ], 201);
            }
            throw new InputErrorException(
                errors: [
                    'warnings' => [
                        'message' => "Compte utilisateur créé avec succès",
                        'variant' => "success"
                    ]
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException $e) {
            if ($request->isJson()) {
                return $this->jsonResponse([
                    'success' => false,
                    'errors' => $e->getErrors() ?: $e->getMessage(),
                ], 422);
            }
            $this->data['errors'] = $e->getErrors();
            $this->data['oldData'] = $data->except(['password']);
            $this->data['activeTab'] = 1;
            $this->replaceUrl();
            return $this->view($request);
        } catch (GateException $e) {
            if ($request->isJson()) {
                return $this->jsonResponse([
                    'success' => false,
                    'errors' => $e->getMessage(),
                ], 403);
            }
            $this->data['errors']['credentials'] = $e->getMessage();
            $this->data['oldData'] = $data->except(['password']);
            $this->data['activeTab'] = 1;
            $this->replaceUrl();
            return $this->view($request);
        }
    }
    public function update(Request $request): Response
    {
        $data = Data::create($request->json());
        $meta = [];
        try {
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!can('users.update', $admin)) {
                throw new GateException;
            }
            $types = $this->authorized_roles($admin->highestRoleLevel());
            $invalid_usernames = "admin,administrateur,administrator,root,superuser,webmaster,moderator,manager,director,ceo,cto,cfo,president,owner,founder,developer,support,helpdesk,info,contact";
            $rules = [
                'id' => 'required|integer|min:1',
                'email' => 'min:10|max:120|email|no_sql|no_html',
                'name' => "min:4|max:120|not_in:{$invalid_usernames}|no_sql|no_html",
                'type' => "in:{$types}|no_sql|no_html",
                'username' => 'username',
                'is_active' => 'bool',
            ];

            if ($data->has('password')) {
                $rules['password'] = "strong_password|min:8|no_sql|no_html";
            }
            $data = $this->validatePost(
                data: $data,
                only: ['id', 'email', 'name', 'username', 'password', 'type', 'is_active'],
                rules: $rules
            );

            User::table()->transactionOrThrow(function () use ($data, $admin, $request, &$meta) {
                $baseUser = User::find($data['id']);
                if (!$baseUser || !$baseUser instanceof User) {
                    throw new FailedProcessingException('Compte introuvable!');
                }

                if ($admin->highestRoleLevel() <= $baseUser->highestRoleLevel()) {
                    throw new GateException("Vous n’êtes pas autorisé à modifier cet utilisateur.");
                }

                if ($data->has('email') && User::alreadyExists($data['email'], 'email')) {
                    throw new FailedProcessingException(errors: ['email' => 'Adresse email déjà utilisée!']);
                }
                if ($data->has('email') && $data['email'] !== $baseUser->getEmail()) {
                    $data['email_verified_at'] = null;
                    $meta['email_verified_at'] = null;
                }
                if ($data->has('username') && User::alreadyExists($data['username'], 'username')) {
                    throw new FailedProcessingException(errors: ['username' => "Nom d'utilisateur déjà utilisé!"]);
                }
                if ($data->has('password')) {
                    $data['password'] = $this->hasher->hash($data['password']);
                    $data['password_changed'] = date('Y-m-d H:i:s');
                }
                if ($data->has('is_active')) {
                    $data['is_active'] = (int) $data['is_active'];
                    if ($data['is_active']) {
                        $data['can_recover'] = 0;
                    }
                }
                if ($data->has('type')) {
                    if (!can('roles.assign', $admin)) {
                        throw new GateException('Vous n’êtes pas autorisé à changer le type au compte');
                    }
                    $role = Role::getIdBySlug($data['type']);
                    if (!$role || !$role instanceof Role) {
                        throw new FailedProcessingException(errors: ['type' => "Type de compte introuvable!"]);
                    }
                    if ($baseUser->hasNoRole()) {
                        $baseUser->assignRole($role);
                    } elseif (!$role->replaceAll($baseUser->getKey())) {
                        throw new FailedProcessingException('Impossible d’assigner le type au compte');
                    }
                    $baseUser->forgetAuthorizationCache();
                    $meta['role'] = $role->name;
                    $meta['type'] = $data['type'];
                }
                $updated = $baseUser->update($data->except(["type", "id"])->toArray());
                if (!$updated) {
                    throw new FailedProcessingException('Impossible de modifier le compte');
                }
                if ($data->has('password')) {
                    $baseUser->forceLogout(UserSession::REASON_SECURITY, (int) $admin->getKey());
                    Activity::record(
                        user_id: (int) $baseUser->getKey(),
                        action: 'Mot de passe réinitialisé par administrateur #' . $admin->getKey(),
                        ip_address: $request->getClientIp(),
                        user_agent: $request->header('User-Agent')
                    );
                    Notification::send('system', [
                        'title' => 'Mot de passe modifié',
                        'message' => 'Un administrateur a réinitialisé votre mot de passe. Les autres sessions ont été déconnectées.',
                    ], [Audience::user((int) $baseUser->getKey())], (int) $admin->getKey());
                }
                if ($data->has('is_active')) {
                    $this->activate($admin, $baseUser, (bool) $data['is_active']);
                }
            });
            $this->eventDispatcher->dispatch(new \App\Events\UserUpdated($data['id']));
            return $this->jsonResponse(
                [
                    "message" => "Modifications enregistrées avec succès",
                    "success" => true,
                    "meta" => $meta,
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = [
                "success" => false,
            ];
            if ($e->getErrors()) {
                $errors['errors'] = $e->getErrors();
            } else {
                $errors['error'] = $e->getMessage();
            }
            return $this->jsonResponse(
                $errors
            );
        }
    }

    public function verifyEmail(Request $request): Response
    {
        try {
            $admin = app()->user();
            if (!$admin instanceof User || !$admin->hasPermission('users.update')) {
                throw new GateException;
            }

            $data = $this->validatePost(
                $request->json(),
                ['id', 'reason'],
                [
                    'id' => 'required|integer|min:1',
                    'reason' => 'required|min:10|max:500|no_html',
                ],
                ['reason' => 'La preuve du contrôle indépendant']
            );
            $target = User::find((int) $data['id']);
            if (!$target instanceof User) {
                throw new FailedProcessingException('Compte introuvable.');
            }
            if ($admin->highestRoleLevel() <= $target->highestRoleLevel()) {
                throw new GateException('Vous n’êtes pas autorisé à vérifier l’adresse de cet utilisateur.');
            }
            if ($target->isEmailVerified()) {
                throw new InputErrorException(errors: ['email' => 'Cette adresse est déjà vérifiée.']);
            }

            $verifiedAt = date('Y-m-d H:i:s');
            if (!$target->setAttribute('email_verified_at', $verifiedAt)->save()) {
                throw new FailedProcessingException('Impossible d’enregistrer la vérification manuelle.');
            }

            Activity::record(
                user_id: (int) $target->getKey(),
                action: 'Vérification manuelle de l’adresse e-mail par administrateur #' . $admin->getKey(),
                properties: (string) $data['reason'],
                ip_address: $request->getClientIp(),
                user_agent: $request->header('User-Agent')
            );
            Notification::send('system', [
                'title' => 'Adresse e-mail vérifiée',
                'message' => 'Un administrateur a vérifié votre adresse après un contrôle indépendant.',
            ], [Audience::user((int) $target->getKey())], (int) $admin->getKey());

            return $this->jsonResponse([
                'success' => true,
                'message' => 'Adresse vérifiée après contrôle manuel.',
                'verified_at' => $verifiedAt,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $exception) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => $exception->getErrors() ?: $exception->getMessage(),
            ], $exception instanceof GateException ? 403 : 422);
        }
    }

    public function delete(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!$admin->hasPermission('users.delete')) {
                throw new GateException;
            }
            $rules = [
                'id' => 'required|numeric|min:1',
            ];
            $data = $this->validatePost(
                data: $data,
                only: ['id'],
                rules: $rules
            );
            User::table()->transactionOrThrow(function () use ($data, $admin) {
                $baseUser = User::find($data['id']);
                if (!$baseUser || !$baseUser instanceof User) {
                    throw new FailedProcessingException('Compte introuvable!');
                }

                if ($admin->highestRoleLevel() <= $baseUser->highestRoleLevel()) {
                    throw new GateException("Vous n’êtes pas autorisé à supprimer cet utilisateur.");
                }

                $deleted = $baseUser->deletePermanently();
                if (!$deleted) {
                    throw new FailedProcessingException('Impossible de supprimer le compte');
                }
            });
            Activity::record(
                user_id: $this->session->getUserId(),
                action: "Suppression du compte ID:$data[id]",
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );
            return $this->jsonResponse(
                [
                    "message" => "Suppression avec succès",
                    "success" => true,
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = [
                "success" => false,
            ];
            $errors['errors'] = !empty($e->getErrors()) ? $e->getErrors() : $e->getMessage();
            return $this->jsonResponse(
                $errors
            );
        }
    }
    public function toggleStatus(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $status = false;
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!can('users.suspend', $admin)) {
                throw new GateException;
            }
            $rules = [
                'id' => 'required|numeric|min:1',
            ];
            $data = $this->validatePost(
                data: $data,
                only: ['id'],
                rules: $rules
            );
            User::table()->transactionOrThrow(function () use ($data, $admin, &$status) {
                $baseUser = User::find($data['id']);
                if (!$baseUser || !$baseUser instanceof User) {
                    throw new FailedProcessingException('Compte introuvable!');
                }

                if ($admin->highestRoleLevel() <= $baseUser->highestRoleLevel()) {
                    throw new GateException("Vous n’êtes pas autorisé à changer le status de cet utilisateur.");
                }
                $status = !$baseUser->is_active();
                $toggled = $baseUser->activate($status);
                if (!$toggled) {
                    throw new FailedProcessingException('Impossible de changer le status du compte');
                }
            });
            Activity::record(
                user_id: $this->session->getUserId(),
                action: "changement de status compte ID:$data[id]",
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );
            return $this->jsonResponse(
                [
                    "success" => true,
                    "status" => $status,
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = [
                "success" => false,
            ];
            $errors['errors'] = !empty($e->getErrors()) ? $e->getErrors() : $e->getMessage();
            return $this->jsonResponse(
                $errors
            );
        }
    }
    public function toggleRole(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!can('roles.assign', $admin)) {
                throw new GateException;
            }
            $adminLevel = $admin->highestRoleLevel();
            $types = $this->authorized_roles($adminLevel);
            $rules = [
                'id' => 'required|numeric|min:1',
                'role' => "in:{$types}|no_sql|no_html",
            ];
            $data = $this->validatePost(
                data: $data,
                only: ['id', 'role'],
                rules: $rules
            );
            $baseUser = User::find($data['id']);
            if (!$baseUser || !$baseUser instanceof User) {
                throw new FailedProcessingException('Compte introuvable!');
            }
            $baseUserLevel = $baseUser->highestRoleLevel();

            if ($adminLevel <= $baseUserLevel) {
                throw new GateException("Vous n’êtes pas autorisé à changer le rôle de ce compte.");
            }

            $role = Role::getIdBySlug($data['role']);
            if (!$role || !$role instanceof Role) {
                throw new FailedProcessingException('Type de compte introuvable!');
            }
            if ($baseUser->hasNoRole()) {
                if (!$baseUser->assignRole($role)) {
                    throw new FailedProcessingException('Impossible d’assigner le rôle au compte');
                }
            } else {
                if (!$role->replaceAll($baseUser->getKey())) {
                    throw new FailedProcessingException('Impossible d’assigner le rôle au compte');
                }
            }
            $baseUser->forgetAuthorizationCache();
            Activity::record(
                user_id: $this->session->getUserId(),
                action: "changement du rôle compte ID:$data[id]",
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );
            return $this->jsonResponse(
                [
                    "success" => true,
                    "status" => $data['role'],
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = [
                "success" => false,
            ];
            $errors['errors'] = !empty($e->getErrors()) ? $e->getErrors() : $e->getMessage();
            return $this->jsonResponse(
                $errors
            );
        }
    }
    public function forceLogout(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $admin = app()->user();
            if (!$admin instanceof User || !can('users.suspend', $admin)) {
                throw new GateException;
            }
            $data = $this->validatePost(
                data: $data,
                only: ['id'],
                rules: [
                    'id' => 'required|numeric|min:1',
                ]
            );

            $baseUser = User::find((int) $data['id']);
            if (!$baseUser instanceof User) {
                throw new FailedProcessingException('Compte introuvable!');
            }
            if ((int) $baseUser->getKey() === (int) $admin->getKey()) {
                throw new GateException('Vous ne pouvez pas forcer votre propre déconnexion.');
            }
            if ($admin->highestRoleLevel() <= $baseUser->highestRoleLevel()) {
                throw new GateException('Vous n’êtes pas autorisé à déconnecter cet utilisateur.');
            }

            $revoked = $baseUser->forceLogout(UserSession::REASON_ADMIN, (int) $admin->getKey());

            Activity::record(
                user_id: $this->session->getUserId(),
                action: "Déconnexion forcée du compte ID:$data[id]",
                ip_address: $request->getClientIp(),
                user_agent: $request->header("User-Agent")
            );

            return $this->jsonResponse([
                'success' => true,
                'message' => 'L’utilisateur a été déconnecté de tous ses appareils.',
                'revoked' => $revoked,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            return $this->jsonResponse([
                'success' => false,
                'errors' => !empty($e->getErrors()) ? $e->getErrors() : $e->getMessage(),
            ]);
        }
    }
    public function stats(Request $request): Response
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $body = $this->validatePost(
                $request->json(),
                ['search', 'date_from', 'date_to'],
                [
                    'search' => 'nullable|string|max:100|no_sql|no_html',
                    'date_from' => 'nullable|date',
                    'date_to' => 'nullable|date',
                ],
                [
                    'search' => 'La recherche',
                    'date_from' => 'Date de début',
                    'date_to' => 'Date de fin',
                ]
            );

            if (!$this->session->isAuthenticated()) {
                return $this->jsonResponse(data: ["sessionExpired" => true]);
            }

            $filters = [
                'search' => trim((string) ($body['search'] ?? '')),
                'date_from' => $body['date_from'] ?? null,
                'date_to' => $body['date_to'] ?? null,
            ];

            $stats = $this->getStats($this->session->getUserId(), $filters);
            if (!$stats) {
                throw new FailedProcessingException("Aucune statistique disponible.");
            }
            return $this->jsonResponse(data: [
                "stats" => $stats,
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
    public function forTickets(Request $request): Response
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $body = $this->validatePost(
                $request->json(),
                ['name'],
                [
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
            $data = User::where('name', 'LIKE', "%$name%")
                ->orWhere('username', 'LIKE', "%$name%")
                ->orWhere('email', 'LIKE', "%$name%")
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
    public function getStats(int|string $user_id, array $filters = []): array
    {
        try {
            $stats = [
                'total' => UserStats::total($filters),
                'active' => UserStats::active($filters),
                'registeredToday' => UserStats::registeredToday($filters),
                'byRole' => UserStats::byRole($filters),
                'forRole' => UserStats::forRole('admin', $filters),
                'onlineUsers' => UserStats::onlineUsers($filters),
                'loginFailuresToday' => UserStats::loginFailuresToday($filters),
                'summary' => UserStats::summary($filters + ['viewer_id' => $user_id]),
            ];
            return $stats;
        } catch (\Throwable $th) {
            return [];
        }
    }
    private function activate(User $admin, User $user, bool $activate = false)
    {
        if (!$user->activate($activate)) {
            throw new FailedProcessingException('Impossible de ' . ($activate ? 'activer' : 'désactiver') . ' le compte');
        }
        $permission = Permission::findByName('account.login');
        if (!$permission) {
            throw new FailedProcessingException('La permission de connexion est introuvable!');
        }
        if (!$admin->canGrantToUser($user, $permission)) {
            throw new GateException;
        }
        if ($activate) {
            if (!$permission->grantToUser($user, false))
                throw new FailedProcessingException('Impossible d\'accorder la permission de connexion à ce compte!');
            $user->forgetAuthorizationCache();
        } else {
            if (!$permission->denyToUser($user->getKey()))
                throw new FailedProcessingException('Impossible de révoquer la permission de connexion à ce compte!');
            $user->forgetAuthorizationCache();
        }

        if (!$activate) {
            $user->forceLogout(UserSession::REASON_DEACTIVATED, (int) $admin->getKey());
        }
    }

    public function notify(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!$admin->hasPermission('notifications.send')) {
                throw new GateException;
            }
            $rules = [
                'ids' => 'required|array|min:1|no_sql|no_html',
                'title' => 'required|string|min:5|no_html',
                'content' => 'required|string|min:10|no_html',
                'type' => 'required|in:success,alert,info,danger,warning,default,pending,system|no_sql|no_html',
                'url' => 'nullable|url|min:5|no_sql|no_html',
            ];
            $data = $this->validatePost(
                data: $data,
                only: ['ids', 'content', 'title', 'type', 'url'],
                rules: $rules,
                labels: [
                    'ids' => 'Les destinataires',
                    'content' => 'Le corps',
                    'title' => 'Le titre',
                ]
            );
            $adminLevel = $admin->highestRoleLevel();

            if ($data['type'] === "system" && $adminLevel !== User::SUPER_LEVEL) {
                throw new GateException("Vous n’êtes pas autorisé à utiliser ce type de notification!");
            }

            if (!$admin->hasAllPermissions(['notifications.create', 'notifications.send'])) {
                throw new GateException("Vous n’êtes pas autorisé à notifier les utilisateurs.");
            }
            $ids = [];
            foreach ($data['ids'] as $id) {
                $baseUser = User::find($id);
                if ($baseUser && $baseUser instanceof User) {
                    $canAdminNotifyThis = $adminLevel == User::SUPER_LEVEL || $adminLevel >= $baseUser->highestRoleLevel();
                    $canUserRecieve = $baseUser->hasPermission('notifications.recieve');
                    if ($canAdminNotifyThis && $canUserRecieve) {
                        $ids[] = $id;
                    }
                }
            }
            if (!$ids) {
                throw new GateException("Les comptes sélectionnés n'ont pas l'autorisation de recevoir des notifications.");
            }
            Notification::send(
                $data['type'],
                [
                    'title' => $data['title'],
                    'message' => $data['content'],
                    'url' => $data['url'] ?? '',
                ],
                Audience::users($ids),
                $admin->getKey()
            );
            return $this->jsonResponse(
                [
                    "message" => "Notification envoyée avec succès a " . count($ids) . " compte(s)",
                    "success" => true,
                ]
            );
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
    public function notifyBroadcast(Request $request): Response
    {
        $data = Data::create($request->json());
        try {
            $admin = app()->user();
            if (!$admin instanceof User) {
                throw new GateException;
            }
            if (!$admin->hasPermission('notifications.send')) {
                throw new GateException;
            }
            $rules = [
                'content' => 'required|string|min:10|no_sql|no_html',
                'title' => 'required|string|min:5|no_sql|no_html',
                'type' => 'required|in:success,alert,info,danger,warning,default,pending,system|no_sql|no_html',
                'url' => 'nullable|url|min:5|no_sql|no_html',
            ];
            $data = $this->validatePost(
                data: $data,
                only: ['content', 'title', 'type', 'url'],
                rules: $rules,
                labels: [
                    'content' => 'Le corps',
                    'title' => 'Le titre',
                ]
            );
            $adminLevel = $admin->highestRoleLevel();
            if (!$admin->hasAllPermissions(['notifications.create', 'notifications.send', 'notifications.toAll'])) {
                throw new GateException("Vous n’êtes pas autorisé à notifier les utilisateurs.");
            }

            if ($data['type'] === "system" && $adminLevel !== User::SUPER_LEVEL) {
                throw new GateException("Vous n’êtes pas autorisé à utiliser ce type de notification!");
            }
            Notification::send(
                $data["type"],
                [
                    'title' => $data['title'],
                    'message' => $data['content'],
                    'url' => $data['url'] ?? '',
                ],
                [Audience::broadcast()]
            );
            return $this->jsonResponse(
                [
                    "message" => "Notification envoyée avec succès",
                    "success" => true,
                ]
            );
        } catch (InputErrorException | InvalidCredentianlsException | FailedProcessingException | GateException $e) {
            $errors = [
                "success" => false,
            ];
            $errors['errors'] = !empty($e->getErrors()) ? $e->getErrors() : $e->getMessage();
            return $this->jsonResponse(
                $errors
            );
        }
    }
    //utilitaires internes
    private function authorized_roles(int $level, string $as = 'string'): string|array|null
    {
        if ($level < User::MODERATOR_LEVEL)
            return null;
        $roles = [];
        foreach (Role::belowLevel($level) as $role) {
            $roles[$role->getSlug()] = $role->getName();
        }

        return match ($as) {
            'string' => implode(',', array_keys($roles)),
            'array' => $roles,
        };
    }
    private function canViewUserGroups(User $user): bool
    {
        return $user->isSuper() || $user->hasPermission('group.management');
    }

    private function canEditUserGroups(User $user): bool
    {
        return $this->canViewUserGroups($user)
            && ($user->isSuper() || $user->hasPermission('group.setMember'));
    }

    /**
     * @return list<Group>
     */
    private function manageableGroups(User $admin): array
    {
        if (!$this->canViewUserGroups($admin)) {
            return [];
        }
        if ($admin->isSuper()) {
            return Group::table()->orderBy('name')->get();
        }

        $groupIds = array_map('intval', GroupUser::table()
            ->where('user_id', '=', (int) $admin->getKey())
            ->where('role_in_group', '=', GroupUser::ROLE_ADMIN)
            ->pluck('group_id'));
        foreach (Group::ownedBy($admin) as $ownedGroup) {
            $groupIds[] = (int) $ownedGroup->getKey();
        }

        $groups = [];
        foreach (array_unique($groupIds) as $groupId) {
            $group = Group::find($groupId);
            if (
                $group instanceof Group
                && $group->isAdmin($admin)
                && $admin->highestRoleLevel() >= $group->administratorLevel()
            ) {
                $groups[] = $group;
            }
        }
        usort($groups, static fn(Group $left, Group $right): int => strcasecmp($left->getName(), $right->getName()));

        return $groups;
    }

    private function isGroupManageable(User $admin, int $groupId): bool
    {
        foreach ($this->manageableGroups($admin) as $group) {
            if ((int) $group->getKey() === $groupId) {
                return true;
            }
        }
        return false;
    }

    private function canAssignGroupMember(User $admin, User $target): bool
    {
        $level = $admin->highestRoleLevel();
        $levels = array_values(array_unique(array_map(
            static fn(Role $role): int => $role->getLevel(),
            Role::all()
        )));
        sort($levels);
        $assignable = array_values(array_filter($levels, static fn(int $candidate): bool => $candidate <= $level));
        foreach ($levels as $candidate) {
            if ($candidate > $level && $candidate < User::SUPER_LEVEL) {
                $assignable[] = $candidate;
                break;
            }
        }

        return in_array($target->highestRoleLevel(), $assignable, true);
    }

    private function replaceUrl(string $url = '/dashboard/users')
    {
        $this->data['replaceUrl'] = $url;
    }
    private function user(bool $asUser = false): array|User
    {
        $userId = $this->session->getUserId();
        if ($userId === null) {
            return [];
        }
        $user = User::table()
            ->where('id', '=', $userId)
            ->select(
                "id",
                "name",
                "email",
                "username",
                "profile_image",
                "is_active",
                "two_factor_method",
                "two_factor_enabled",
                "email_verified_at",
                "phone",
            )->first();
        if (!$user) {
            return [];
        }
        if ($asUser)
            return $user;
        return $user->toArray();
    }
}
