<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Permission;
use App\Models\PermissionRole;
use App\Models\PermissionUser;
use App\Models\User;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use Core\Support\Date as SupportDate;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class PermissionManagementController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {
    }

    public function index(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);

        $filters = $request->only(['q', 'page', 'perPage']);
        $search = mb_substr(trim((string) ($filters['q'] ?? '')), 0, 100);
        $page = min(100000, max(1, (int) ($filters['page'] ?? 1)));
        $perPage = in_array((int) ($filters['perPage'] ?? 25), [5, 10, 25, 50, 100], true)
            ? (int) ($filters['perPage'] ?? 25)
            : 25;

        $query = Permission::table()
            ->select('id', 'name', 'description', 'created_at', 'updated_at');
        if ($search !== '') {
            $query->where(function ($filterQuery) use ($search): void {
                $filterQuery->where('name', 'LIKE', '%' . $search . '%')
                    ->orWhere('description', 'LIKE', '%' . $search . '%');
            });
        }

        $query->orderBy('name', 'ASC');
        $paginated = $query->paginate($page, $perPage);
        if ($paginated->currentPage() > $paginated->lastPage()) {
            $paginated = $query->paginate($paginated->lastPage(), $perPage);
        }
        $rows = array_map(
            static fn(Permission $permission): array => [
                'id' => (int) $permission->getKey(),
                'name' => $permission->getAttribute('name'),
                'description' => $permission->getAttribute('description'),
                'created_at' => SupportDate::diffForHumans($permission->getAttribute('created_at') ?? date("y-m-d")),
                'updated_at' => $permission->getAttribute('updated_at'),
            ],
            $paginated->items()
        );
        $pagination = [
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'total' => $paginated->total(),
            'per_page' => $paginated->perPage(),
        ];

        if (
            $request->isJson()
            || str_contains($request->header('Accept', '') ?? '', 'application/json')
        ) {
            return $this->jsonResponse([
                'data' => $rows,
                'meta' => $pagination,
                'success' => true,
            ]);
        }

        return $this->renderPage([
            'permissions' => $rows,
            'filters' => ['q' => $search, 'perPage' => $perPage],
            'pagination' => $pagination,
            'canCreate' => $this->canPerform($user, 'permissions.create'),
            'canEdit' => $this->canPerform($user, 'permissions.edit'),
            'canDelete' => $this->canPerform($user, 'permissions.delete'),
            'activeNavTab' => 'permissions',
            'showHome' => true,
            'breadcrumbs' => [['label' => 'Gestion des permissions']],
        ]);
    }

    public function save(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id', 'name', 'description'],
                [
                    
                    'id' => 'numeric|min:1',
                    'name' => 'required|string|max:100|no_html',
                    'description' => 'string|max:500|no_html',
                ]
            );

            $id = $body->has('id') ? $this->validatedId($body['id']) : null;
            $this->assertCanPerform($user, $id === null ? 'permissions.create' : 'permissions.edit');
            $name = trim((string) $body['name']);
            if (!Permission::isValidName($name)) {
                throw new InvalidArgumentException(
                    'Le nom doit respecter le format ressource.action (minuscules, chiffres, tirets ou underscores).'
                );
            }

            $duplicate = Permission::where('name', '=', $name)->first();
            if ($duplicate !== null && (int) $duplicate->getKey() !== $id) {
                throw new InvalidArgumentException('Une permission portant ce nom existe déjà.');
            }

            $description = trim((string) ($body['description'] ?? ''));
            $attributes = [
                'name' => $name,
                'description' => $description === '' ? null : $description,
            ];

            if ($id === null) {
                Permission::create($attributes);
                $message = 'La permission a été créée.';
            } else {
                $permission = Permission::find($id);
                if ($permission === null) {
                    throw new NotFoundHttpException();
                }
                $permission->update($attributes);
                $message = 'La permission a été modifiée.';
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
        } catch (PDOException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                return $this->jsonResponse([
                    'success' => false,
                    'errors' => 'Une permission portant ce nom existe déjà.',
                ], 409);
            }

            throw $exception;
        }
    }

    public function delete(Request $request)
    {
        $user = $this->requireUser();
        $this->assertCanView($user);
        $this->assertCanPerform($user, 'permissions.delete');
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id'],
                [ 'id' => 'required|numeric|min:1']
            );
            $permission = Permission::find($this->validatedId($body['id']));
            if ($permission === null) {
                throw new NotFoundHttpException();
            }

            $permissionId = (int) $permission->getKey();
            Permission::table()->transactionOrThrow(function () use ($permission, $permissionId): void {
                PermissionRole::table()
                    ->where('permission_id', '=', $permissionId)
                    ->forceDelete();
                PermissionUser::table()
                    ->where('permission_id', '=', $permissionId)
                    ->forceDelete();
                if (!$permission->forceDelete()) {
                    throw new RuntimeException('La permission n’a pas pu être supprimée.');
                }
            });

            return $this->jsonResponse([
                'success' => true,
                'message' => 'La permission et ses attributions ont été supprimées définitivement.',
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

    private function renderPage(array $data)
    {
        $user = $this->requireUser();
        $csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
        $permissions = $user->effectivePermissions('string');

        return $this->factory->renderWithLayout('app', 'dashboard', array_merge([
            'title' => 'Gestion des permissions',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $permissions,
            'errors' => [],
            'content_name' => 'dashboard.permission-management',
        ], $data));
    }

    private function assertCanView(User $user): void
    {
        if (
            !$user->isSuper()
            && (
                $user->highestRoleLevel() < User::ADMIN_LEVEL
                || !$user->hasPermission('permissions.management')
            )
        ) {
            throw new NotFoundHttpException();
        }
    }

    private function assertCanPerform(User $user, string $permission): void
    {
        if (
            !$user->isSuper()
            && (
                $user->highestRoleLevel() < User::ADMIN_LEVEL
                || !$user->hasPermission('permissions.management')
                || !$user->hasPermission($permission)
            )
        ) {
            throw new NotFoundHttpException();
        }
    }

    private function canPerform(User $user, string $permission): bool
    {
        return $user->isSuper()
            || (
                $user->highestRoleLevel() >= User::ADMIN_LEVEL
                && $user->hasPermission('permissions.management')
                && $user->hasPermission($permission)
            );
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
            throw new InvalidArgumentException('La permission demandée est invalide.');
        }

        return $id;
    }

    private function registerCsrf(): void
    {
        $this->csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
    }
}
