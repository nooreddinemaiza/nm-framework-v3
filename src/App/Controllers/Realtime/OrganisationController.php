<?php

declare(strict_types=1);

namespace App\Controllers\Realtime;

use App\Controllers\Controller;
use App\Models\User;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Realtime\Models\RealtimeOrganization;
use Core\Support\Data\Data;
use Core\Support\Date as SupportDate;
use Core\View\ViewFactory;

final class OrganisationController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {

        if (!app()->getConfig()->getBool('realtime.on'))
            throw new GateException("Le service websocket n'est pas configuré!");
    }
    public function index(
        string $content_name = 'realtime-organisations',
        array $breadcrumbs = [['label' => 'Cannaux temps réél']],
    ) {
        $user = $this->requireSuperAdmin();
        $permissions = $user->effectivePermissions('string');
        $this->register_csrf($this->session);
        return $this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Canaux temps réel',
            'csrf_token' => $this->csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $permissions,
            'content_name' => "dashboard.{$content_name}",
            'activeNavTab' => 'realtime-channels',
            'showHome' => true,
            'breadcrumbs' => $breadcrumbs,
            'data' => $this->data,
        ]);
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
            $body = $this->validatePost(
                $request->json(),
                ['page', 'per_page', 'search', 'date_from', 'date_to', 'sort_by', 'sort_dir', 'status'],
                [
                    'page' => 'nullable|integer|min:1',
                    'per_page' => 'nullable|integer|min:1|max:100',
                    'search' => 'nullable|string|max:100|no_sql|no_html',
                    'date_from' => 'nullable|date',
                    'date_to' => 'nullable|date',
                    'sort_by' => "nullable|in:id,name",
                    'sort_dir' => 'nullable|in:asc,desc',
                    'status' => "nullable|in:all,active,inactive",
                ],
                [
                    'per_page' => 'Nombre de ligne par page',
                    'search' => 'La recherche',
                    'date_from' => 'Date de début',
                    'date_to' => 'Date de fin',
                    'sort_by' => 'L\'élément d\'ordre ',
                    'sort_dir' => 'La direction d\'ordre',
                    'status' => "Regroupement par status",
                ]
            );
            $body['sort_by'] = !empty($body['sort_by']) ? $body['sort_by'] : "created_at";
            $body['sort_by'] = "o.$body[sort_by]";
            $paginated = RealtimeOrganization::paginate($body);

            if (!$paginated->items()) {
                throw new InputErrorException(
                    errors: [
                        "Aucune organisation est trouvée, veuillez créer des unes!"
                    ]
                );
            }
            $organizations = array_map(function ($item) {
                $clone = new \stdClass();
                $clone->id = $item->id;
                $clone->name = $item->name;
                $clone->slug = $item->slug;
                $clone->description = $item->description;
                $clone->status = $item->status;
                $clone->created_at = SupportDate::diffForHumans($item->created_at);
                $clone->children = $item->children ?? 0;
                $clone->rules = $item->rules ?? 0;
                return $clone;
            }, $paginated->items());

            return $this->jsonResponse(data: [
                "data" => $organizations,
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
    public function slugs(Request $request)
    {
        try {
            if (!$request->wantsJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $slugs = RealtimeOrganization::slugs();
            if (!$slugs)
                throw new FailedProcessingException('Aucun canal est trouvé, veuillez créer un!');
            return $this->jsonResponse(data: [
                "data" => $slugs,
                "success" => true,
            ]);
        } catch (FailedProcessingException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                    "data" => [],
                ]
            );
        }
    }
    public function new(Request $request): Response
    {
        try {
            $this->requireSuperAdmin();
            $data = $this->validatePost(
                data: $request->json(),
                only: ['slug', 'name', 'description', 'status'],
                rules: [
                    'slug' => 'min:1|max:50|slug|no_sql|no_html',
                    'name' => "min:5|max:50|no_sql|no_html",
                    'description' => 'max:250|no_sql|no_html',
                    'status' => "in:active,inactive",
                ],
                labels: [
                    'slug' => 'slug',
                    'name' => "titre",
                    'description' => 'description',
                    'status' => "status",
                ]
            );

            RealtimeOrganization::table()->transactionOrThrow(function () use ($data) {
                if (RealtimeOrganization::alreadyExists($data['slug'], 'slug')) {
                    throw new FailedProcessingException(errors: ['slug' => 'Le slug est déjà utilisé!']);
                }
                RealtimeOrganization::create($data->toArray());
            });
            return $this->jsonResponse([
                "success" => true,
                "message" => "Le canal a été créé avec succès",
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
    public function edit(Request $request): Response
    {
        try {
            $this->requireSuperAdmin();
            $data = Data::create($request->json())->only(['id', 'slug', 'name', 'description', 'status']);
            $rules = [
                'id' => 'required|integer|min:1|no_sql|no_html',
            ];
            $labels = [];
            if ($data->has('slug'))
                $rules['slug'] = 'required|min:1|max:50|slug|no_sql|no_html';
            if ($data->has('name')) {
                $rules['name'] = "required|min:5|max:50|no_sql|no_html";
                $labels['name'] = "titre";
            }
            if ($data->has('description'))
                $rules['description'] = 'nullable|max:250|string|no_sql|no_html';
            if ($data->has('status'))
                $rules['status'] = "required|in:active,inactive";
            $data = $this->validatePost(
                data: $data,
                rules: $rules,
                labels: $labels
            );
            RealtimeOrganization::table()->transactionOrThrow(function () use ($data) {
                $baseOne = RealtimeOrganization::find($data['id']);
                if (!$baseOne)
                    throw new FailedProcessingException("Le canal avec l'id({$data['id']}) est introuvable!");
                $changes = new Data();
                $same = new Data();
                foreach ($data->except(['id'])->toArray() as $key => $value) {
                    if ($baseOne->$key != $value)
                        $changes[$key] = $value;
                }
                if ($changes->has("slug") && RealtimeOrganization::alreadyExists($changes['slug'], 'slug')) {
                    throw new FailedProcessingException(errors: ['slug' => 'Le slug est déjà utilisé!']);
                }
                if (!$baseOne->update($changes->toArray()))
                    throw new FailedProcessingException;
            });
            return $this->jsonResponse([
                "success" => true,
                "message" => "Le canal a été modifiée avec succès",
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
    public function toggleStatus(Request $request): Response
    {
        $newStatus = null;
        try {
            $this->requireSuperAdmin();
            $data = Data::create($request->json())->only(['id']);
            $rules = [
                'id' => 'required|integer|min:1|no_sql|no_html',
            ];

            $data = $this->validatePost(
                data: $data,
                rules: $rules,
            );
            RealtimeOrganization::table()->transactionOrThrow(function () use ($data, &$newStatus) {
                $baseOne = RealtimeOrganization::find($data['id']);
                if (!$baseOne)
                    throw new FailedProcessingException("Le canal avec l'id({$data['id']}) est introuvable!");
                $newStatus = $baseOne->status == 'active' ? 'inactive' : 'active';
                if (!$baseOne->setStatus($newStatus))
                    throw new GateException();
            });
            return $this->jsonResponse([
                "success" => true,
                "message" => "Le status a été modifié avec succès",
                "newStatus" => $newStatus,
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
    public function delete(Request $request): Response
    {
        try {
            $this->requireSuperAdmin();
            $data = Data::create($request->json())->only(['id']);
            $rules = [
                'id' => 'required|integer|min:1|no_sql|no_html',
            ];

            $data = $this->validatePost(
                data: $data,
                rules: $rules,
            );
            RealtimeOrganization::table()->transactionOrThrow(function () use ($data) {
                $baseOne = RealtimeOrganization::find($data['id']);
                if (!$baseOne)
                    throw new FailedProcessingException("Le canal avec l'id({$data['id']}) est introuvable!");
                if (!$baseOne->delete())
                    throw new GateException();
            });
            return $this->jsonResponse([
                "success" => true,
                "message" => "Le canal a été supprimée avec succès",
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
    public function deleteSelection(Request $request): Response
    {
        try {
            $this->requireSuperAdmin();
            $data = Data::create($request->json())->only(['ids']);
            $rules = [
                'ids' => 'required|array|min:1|no_sql|no_html',
            ];

            $data = $this->validatePost(
                data: $data,
                rules: $rules,
            );
            RealtimeOrganization::table()->transactionOrThrow(function () use ($data) {
                $baseOnes = RealtimeOrganization::table()->whereIn('id', $data['ids'])->delete();
                if (!$baseOnes)
                    throw new FailedProcessingException("La sélection passée est introuvable!");
            });
            return $this->jsonResponse([
                "success" => true,
                "message" => "La sélection a été supprimée avec succès",
            ]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new GateException();
        }
        return $user;
    }
    private function errorResponse(\Throwable $exception)
    {
        $errors =
            $exception instanceof InputErrorException ||
            $exception instanceof FailedProcessingException ||
            $exception instanceof GateException ||
            $exception instanceof InvalidCredentianlsException
            ? ($exception->getErrors() ?: $exception->getMessage())
            : $exception->getMessage();
        return $this->jsonResponse(['success' => false, 'errors' => $errors], 422);
    }
}
