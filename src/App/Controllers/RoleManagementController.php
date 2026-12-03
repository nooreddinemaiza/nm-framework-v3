<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Permission;
use App\Models\PermissionRole;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class RoleManagementController extends Controller
{
    private const array CORE_ROLE_LEVELS = [
        User::SUPER_SLUG => User::SUPER_LEVEL,
        User::ADMIN_SLUG => User::ADMIN_LEVEL,
        User::MODERATOR_SLUG => User::MODERATOR_LEVEL,
        User::MEMBER_SLUG => User::MEMBER_LEVEL,
    ];

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {
    }

    public function index(Request $request)
    {
        $roles = $this->roleRows();

        if ($request->wantsJson()) {
            return $this->jsonResponse(['data' => $roles, 'success' => true]);
        }

        return $this->renderPage([
            'roles' => $roles,
            'permissions' => Permission::grouped(Permission::list(['id', 'name', 'description'])),
            'reservedPermissionIds' => Permission::roleRestrictedIds(),
            'allPermissionIds' => array_map(
                static fn(Permission $permission): int => (int) $permission->getKey(),
                Permission::all()
            ),
            'activeNavTab' => 'roles',
            'showHome' => true,
            'breadcrumbs' => [['label' => 'Gestion des rôles']],
        ]);
    }

    public function save(Request $request)
    {
        $this->requireSuperAdmin();
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id', 'name', 'slug', 'description', 'level'],
                [
                    
                    'id' => 'numeric|min:1',
                    'name' => 'required|string|max:100|no_html',
                    'slug' => 'required|string|max:100|no_html',
                    'description' => 'string|max:500|no_html',
                    'level' => 'required|numeric|min:0|max:100',
                ]
            );

            $id = $body->has('id') ? $this->validatedId($body['id']) : null;
            $role = $id === null ? null : Role::find($id);
            if ($id !== null && $role === null) {
                throw new NotFoundHttpException();
            }

            $slug = trim((string) $body['slug']);
            if (!preg_match('/^[a-z][a-z0-9-]*$/', $slug)) {
                throw new InvalidArgumentException(
                    'Le slug doit commencer par une minuscule et contenir uniquement des minuscules, chiffres ou tirets.'
                );
            }
            if ($role !== null && $slug !== $role->getSlug()) {
                throw new InvalidArgumentException('Le slug d’un rôle existant ne peut pas être modifié.');
            }

            $duplicate = Role::where('slug', '=', $slug)->first();
            if ($duplicate !== null && (int) $duplicate->getKey() !== $id) {
                throw new InvalidArgumentException('Un rôle portant ce slug existe déjà.');
            }

            $level = (int) $body['level'];
            if ($role !== null && isset(self::CORE_ROLE_LEVELS[$role->getSlug()])) {
                if ($level !== self::CORE_ROLE_LEVELS[$role->getSlug()]) {
                    throw new InvalidArgumentException('Le niveau des rôles système est réservé et ne peut pas être modifié.');
                }
            } elseif ($level < User::MEMBER_LEVEL || $level >= User::SUPER_LEVEL) {
                throw new InvalidArgumentException('Le niveau d’un rôle personnalisé doit être compris entre 0 et 99.');
            }

            $attributes = [
                'name' => trim((string) $body['name']),
                'description' => trim((string) ($body['description'] ?? '')) ?: null,
                'level' => $level,
            ];

            if ($role === null) {
                $attributes['slug'] = $slug;
                Role::create($attributes);
                $message = 'Le rôle a été créé.';
            } else {
                $role->update($attributes);
                $message = 'Le rôle a été modifié.';
            }

            return $this->jsonResponse(['success' => true, 'message' => $message]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
        } catch (PDOException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                return $this->jsonResponse(['success' => false, 'errors' => 'Un rôle portant ce slug existe déjà.'], 409);
            }

            throw $exception;
        }
    }

    public function permissions(Request $request)
    {
        $this->requireSuperAdmin();
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id'],
                [ 'id' => 'required|numeric|min:1']
            );
            $role = Role::find($this->validatedId($body['id']));
            if ($role === null) {
                throw new NotFoundHttpException();
            }

            $permissionIds = $role->getSlug() === User::SUPER_SLUG
                ? array_map(
                    static fn(Permission $permission): int => (int) $permission->getKey(),
                    Permission::all()
                )
                : array_map(
                    'intval',
                    PermissionRole::table()->where('role_id', '=', (int) $role->getKey())->pluck('permission_id')
                );

            return $this->jsonResponse([
                'success' => true,
                'permission_ids' => array_values(array_unique($permissionIds)),
                'locked' => $role->getSlug() === User::SUPER_SLUG,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function updatePermissions(Request $request)
    {
        $this->requireSuperAdmin();
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id', 'added', 'removed'],
                [
                    
                    'id' => 'required|numeric|min:1',
                    'added' => 'array',
                    'removed' => 'array',
                ]
            );
            $role = Role::find($this->validatedId($body['id']));
            if ($role === null) {
                throw new NotFoundHttpException();
            }
            if ($role->getSlug() === User::SUPER_SLUG) {
                throw new InvalidArgumentException(
                    'Le rôle super-admin possède toujours toutes les permissions et ne peut pas être personnalisé.'
                );
            }

            $added = $this->validatedIds($body->has('added') ? $body['added'] : [], 'permission');
            $removed = $this->validatedIds($body->has('removed') ? $body['removed'] : [], 'permission');
            if (array_intersect($added, $removed) !== []) {
                throw new InvalidArgumentException('Une permission ne peut pas être ajoutée et retirée dans la même requête.');
            }
            if (count($added) + count($removed) > 500) {
                throw new InvalidArgumentException('Trop de permissions sont incluses dans cette modification.');
            }

            $currentIds = array_map(
                'intval',
                PermissionRole::table()->where('role_id', '=', (int) $role->getKey())->pluck('permission_id')
            );
            $added = array_values(array_diff($added, $currentIds));
            $removed = array_values(array_intersect($removed, $currentIds));
            if ($added === [] && $removed === []) {
                return $this->jsonResponse([
                    'success' => true,
                    'message' => 'Aucune modification n’était nécessaire.',
                    'result' => ['added' => 0, 'removed' => 0],
                ]);
            }

            $permissionIds = array_values(array_unique([...$added, ...$removed]));
            $permissions = Permission::table()->whereIn('id', $permissionIds)->get();
            if (count($permissions) !== count($permissionIds)) {
                throw new InvalidArgumentException('La sélection contient une permission inconnue.');
            }
            $permissionById = [];
            foreach ($permissions as $permission) {
                $permissionById[(int) $permission->getKey()] = $permission;
            }
            foreach ($added as $permissionId) {
                if (
                    $permissionById[$permissionId]->isSuperAdminOnly()
                    || $permissionById[$permissionId]->isSingleAdminOnly()
                ) {
                    throw new InvalidArgumentException(
                        'Cette permission ne peut pas être attribuée à un rôle.'
                    );
                }
            }

            Role::table()->transactionOrThrow(function () use ($role, $added, $removed, $permissionById): void {
                foreach ($added as $permissionId) {
                    if (!$role->grantPermission($permissionById[$permissionId])) {
                        throw new RuntimeException('Une permission n’a pas pu être accordée au rôle.');
                    }
                }
                foreach ($removed as $permissionId) {
                    if (!$role->revokePermission($permissionById[$permissionId])) {
                        throw new RuntimeException('Une permission n’a pas pu être retirée du rôle.');
                    }
                }
            });

            return $this->jsonResponse([
                'success' => true,
                'message' => $this->permissionChangeMessage(count($added), count($removed)),
                'result' => ['added' => count($added), 'removed' => count($removed)],
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
        }
    }

    public function delete(Request $request)
    {
        $this->requireSuperAdmin();
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id', 'replacement_role_id'],
                [
                    
                    'id' => 'required|numeric|min:1',
                    'replacement_role_id' => 'numeric|min:1',
                ]
            );
            $role = Role::find($this->validatedId($body['id']));
            if ($role === null) {
                throw new NotFoundHttpException();
            }
            if (isset(self::CORE_ROLE_LEVELS[$role->getSlug()])) {
                throw new InvalidArgumentException('Un rôle système ne peut pas être supprimé.');
            }

            $roleId = (int) $role->getKey();
            $replacement = null;
            if ($body->has('replacement_role_id')) {
                $replacementId = $this->validatedId($body['replacement_role_id']);
                if ($replacementId === $roleId) {
                    throw new InvalidArgumentException('Le rôle de remplacement doit être différent du rôle supprimé.');
                }
                $replacement = Role::find($replacementId);
                if ($replacement === null || $replacement->getSlug() === User::SUPER_SLUG) {
                    throw new InvalidArgumentException('Sélectionnez un rôle de remplacement valide.');
                }
            }

            $migratedUsers = 0;
            Role::table()->transactionOrThrow(function () use ($role, $roleId, $replacement, &$migratedUsers): void {
                $userIds = array_values(array_unique(array_map(
                    'intval',
                    RoleUser::table()->where('role_id', '=', $roleId)->pluck('user_id')
                )));
                if ($userIds !== [] && $replacement === null) {
                    throw new InvalidArgumentException(
                        'Ce rôle est encore attribué. Sélectionnez le rôle de remplacement pour ses utilisateurs.'
                    );
                }

                if ($replacement !== null) {
                    foreach ($userIds as $userId) {
                        if (!$replacement->isAssignedTo($userId) && !$replacement->assignTo($userId)) {
                            throw new RuntimeException('Un utilisateur n’a pas pu recevoir le rôle de remplacement.');
                        }
                    }
                    $migratedUsers = count($userIds);
                }

                RoleUser::table()->where('role_id', '=', $roleId)->forceDelete();
                PermissionRole::table()->where('role_id', '=', $roleId)->forceDelete();
                if (!$role->forceDelete()) {
                    throw new RuntimeException('Le rôle n’a pas pu être supprimé.');
                }
            });

            $message = $migratedUsers === 0
                ? 'Le rôle a été supprimé.'
                : $migratedUsers . ' utilisateur(s) ont été réaffectés à « ' . $replacement->getName()
                . ' » et le rôle a été supprimé.';

            return $this->jsonResponse(['success' => true, 'message' => $message]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function roleRows(): array
    {
        $roles = Role::table()->orderBy('level', 'DESC')->orderBy('name', 'ASC')->get();
        $totalPermissions = Permission::table()->count();
        $userCounts = [];
        foreach (
            RoleUser::table()
                ->select('role_id')
                ->selectRaw('COUNT(*) AS user_count')
                ->groupBy('role_id')
                ->get() as $count
        ) {
            $userCounts[(int) $count->getAttribute('role_id')] = (int) $count->getAttribute('user_count');
        }
        $permissionCounts = [];
        foreach (
            PermissionRole::table()
                ->select('role_id')
                ->selectRaw('COUNT(*) AS permission_count')
                ->groupBy('role_id')
                ->get() as $count
        ) {
            $permissionCounts[(int) $count->getAttribute('role_id')] = (int) $count->getAttribute('permission_count');
        }

        return array_map(
            static fn(Role $role): array => [
                'id' => (int) $role->getKey(),
                'name' => $role->getName(),
                'slug' => $role->getSlug(),
                'description' => (string) ($role->getAttribute('description') ?? ''),
                'level' => $role->getLevel(),
                'user_count' => $userCounts[(int) $role->getKey()] ?? 0,
                'permission_count' => $role->getSlug() === User::SUPER_SLUG
                    ? $totalPermissions
                    : ($permissionCounts[(int) $role->getKey()] ?? 0),
                'protected' => isset(self::CORE_ROLE_LEVELS[$role->getSlug()]),
                'permissions_locked' => $role->getSlug() === User::SUPER_SLUG,
            ],
            $roles
        );
    }

    private function renderPage(array $data)
    {
        $user = app()->user();
        if (!$user instanceof User || !$user->is_active() || !$user->hasPermission('roles.view')) {
            throw new NotFoundHttpException();
        }
        $csrfManager = new CsrfTokenManager($this->session, 'csrf_token');

        return $this->factory->renderWithLayout('app', 'dashboard', array_merge([
            'title' => 'Gestion des rôles',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),

            'admin_permissions' => $user->effectivePermissions('string'),
            'errors' => [],
            'content_name' => 'dashboard.role-management',
        ], $data));
    }

    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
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
    private function validatedIds(mixed $ids, string $label): array
    {
        if (!is_array($ids)) {
            throw new InvalidArgumentException('La liste des ' . $label . 's est invalide.');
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

        return implode(' et ', $parts) . ' au rôle.';
    }

    private function errorResponse(
        InputErrorException|InvalidCredentianlsException|InvalidArgumentException $exception
    ) {
        $errors = $exception instanceof InputErrorException || $exception instanceof InvalidCredentianlsException
            ? ($exception->getErrors() ?: $exception->getMessage())
            : $exception->getMessage();

        return $this->jsonResponse(['success' => false, 'errors' => $errors], 422);
    }

    private function registerCsrf(): void
    {
        $this->csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
    }
}
