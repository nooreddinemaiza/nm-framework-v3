<?php

declare(strict_types=1);

namespace App\Controllers\Realtime;

use App\Controllers\Controller;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Realtime\Access\ChannelRule;
use Core\Realtime\Models\RealtimeChannelRule;
use Core\Realtime\Models\RealtimeOrganization;
use Core\Security\CsrfTokenManager;
use Core\Support\Data\Data;
use Core\Support\Date;
use Core\View\ViewFactory;
use InvalidArgumentException;

final class ChannelRuleManagementController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {
        if (!app()->getConfig()->getBool('realtime.on'))
            throw new GateException("Le service websocket n'est pas configuré!");
    }
    public function index()
    {
        $user = $this->requireSuperAdmin();
        $csrfManager = new CsrfTokenManager($this->session, 'csrf_token');

        return $this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Règles des canaux temps réel',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),

            'admin_permissions' => $user->effectivePermissions('string'),
            'errors' => [],
            'content_name' => 'dashboard.realtime-channel-rules',
            'activeNavTab' => 'realtime-channel-rules',
            'showHome' => true,
            'breadcrumbs' => [
                ['label' => 'Cannaux temps réél', 'url' => '/dashboard/realtime/channels'],
                ['label' => 'Régles'],
            ],
        ]);
    }
    public function new(Request $request)
    {
        $this->requireSuperAdmin();
        $this->registerCsrf();

        try {
            $data = Data::create($request->isJson() ? $request->json() : $request->all());
            $body = $this->validatePost(
                $data,
                [
                    'id',
                    'name',
                    'channel',
                    'motif',
                    'action',
                    'effect',
                    'subject_type',
                    'subject_value',
                    'subject_param',
                    'auto_subscribe',
                    'enabled',
                ],
                [
                    'name' => 'required|string|max:100|no_html',
                    'channel' => "required|string|max:128",
                    'motif' => 'required|string|max:128',
                    'action' => 'required|string|in:subscribe,publish|default:subscribe',
                    'effect' => 'required|string|in:allow,deny|default:allow',
                    'subject_type' => 'required|string|in:any,user,group,role,param_user,resolver|default:any',
                ],
                [
                    'name' => 'titre',
                    'channel' => "canal",
                    'effect' => 'effet',
                    'subject_type' => 'type de sujet',
                    'subject_value' => 'Valeur du sujet',
                    'subject_param' => 'Paramètre du motif',
                ],
            );
            $body['pattern'] = "$body[channel].$body[motif]";
            $org = RealtimeOrganization::findBySlug($body['channel']);
            if (!$org)
                throw new FailedProcessingException("Canal choisit est introuvable");
            $org_id = $org->getKey();

            $attributes = [
                'name' => trim((string) $body['name']),
                'organization_id' => $org_id,
                'pattern' => trim((string) $body['pattern']),
                'action' => trim((string) $body['action']),
                'effect' => trim((string) $body['effect']),
                'subject_type' => trim((string) $body['subject_type']),
                'subject_value' => $this->optionalString($body['subject_value'] ?? null),
                'subject_param' => $this->optionalString($body['subject_param'] ?? null),
                'auto_subscribe' => $this->booleanValue($body['auto_subscribe'] ?? false, 'auto_subscribe') ? 1 : 0,
                'enabled' => $this->booleanValue($body['enabled'] ?? true, 'enabled') ? 1 : 0,
                'is_system' =>  0,
                'created_at' => Date::now()->format('Y-m-d H:i:s'),
            ];
            if ($attributes['name'] === '') {
                throw new InvalidArgumentException('Le nom de la règle est obligatoire.');
            }

            ChannelRule::fromRow($attributes + ['id' => $id ?? 0]);

            RealtimeChannelRule::create($attributes);
            return $this->jsonResponse(['success' => true, 'message' => 'La règle de canal a été créée.']);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
        }
    }
    public function edit(Request $request)
    {
        $this->requireSuperAdmin();
        $this->registerCsrf();

        try {
            $data = Data::create($request->isJson() ? $request->json() : $request->all());

            $body = $this->validatePost(
                $data,
                [
                    'id',
                    'name',
                    'channel',
                    'motif',
                    'action',
                    'effect',
                    'subject_type',
                    'subject_value',
                    'subject_param',
                    'auto_subscribe',
                    'enabled',
                ],
                [
                    'id' => 'required|integer|min:1',
                    'name' => 'string|max:100|no_html',
                    'channel' => "string|max:128",
                    'motif' => 'string|max:128',
                    'action' => 'string|in:subscribe,publish|default:subscribe',
                    'effect' => 'string|in:allow,deny|default:allow',
                    'subject_type' => 'string|in:any,user,group,role,param_user,resolver|default:any',
                ],
                [
                    'name' => 'titre',
                    'channel' => "canal",
                    'effect' => 'effet',
                    'subject_type' => 'type de sujet',
                    'subject_value' => 'Valeur du sujet',
                    'subject_param' => 'Paramètre du motif',
                ],
            );
            $id = $data->has('id') ? $this->validatedId($data['id']) : null;

            $rule = $id === null ? null : RealtimeChannelRule::find($id);
            if ($id !== null && ($rule === null || !$rule instanceof RealtimeChannelRule)) {
                throw new NotFoundHttpException('Régle introuvable!');
            }
            if ($body->has('enabled'))
                $body['enabled'] = $this->booleanValue($body['enabled'], 'enabled') ? 1 : 0;
            if ($body->has('auto_subscribe'))
                $body['auto_subscribe'] = $this->booleanValue($body['auto_subscribe'], 'auto_subscribe') ? 1 : 0;
            if ($body->has('channel') || $body->has('motif')) {
                [$prefix, $suffix] = explode('.', $rule->pattern, 2);
                if ($body->has('channel')) {
                    $org = RealtimeOrganization::findBySlug($body['channel']);
                    if (!$org)
                        throw new FailedProcessingException("Canal choisit est introuvable");
                    $org_id = $org->getKey();
                    $body['organization_id'] = $org_id;
                    $prefix = $body['channel'];
                }
                if ($body->has('motif')) {
                    $suffix = $body['motif'];
                }
                $body['pattern'] = implode(".", [$prefix, $suffix]);
            }
            $changes = [];
            foreach ($body->toArray() as $key => $value) {
                if ($rule->$key !== null && $rule->$key != $value) {
                    $changes[$key] = $value;
                }
            }
            if (!$changes)
                throw new FailedProcessingException("Aucun changement détécté!");

            if (!empty($changes['subject_type'])) {
                $subjectType = $changes['subject_type'];
                $types = [
                    'user' => 'Utilisateur',
                    'group' => 'Groupe',
                    'role' => 'Rôle',
                    'resolver' => 'Résolveur'
                ];
                $needsValue = in_array($subjectType, array_keys($types), true);
                $subjectValue = $changes['subject_value'] ?? $rule->getAttribute('subject_value');
                if ($needsValue && !$subjectValue)
                    throw new FailedProcessingException(errors: ['subject_value' => "Le sujet {$types[$subjectType]} exige Valeur du sujet."]);

                switch ($subjectType) {
                    case 'user':
                        $exists = is_integer($subjectValue) && User::alreadyExists($subjectValue);
                        if (!$exists)
                            throw new FailedProcessingException(errors: ['subject_value' => "L'utilisateur avec l'ID {$subjectValue} n'existe pas!"]);
                    case 'group':
                        $exists = is_string($subjectValue) && Group::findBySlug($subjectValue);
                        if (!$exists)
                            throw new FailedProcessingException(errors: ['subject_value' => "Le groupe avec le slug {$subjectValue} n'existe pas!"]);
                    case 'role':
                        $exists = is_string($subjectValue) && Role::findBySlug($subjectValue);
                        if (!$exists)
                            throw new FailedProcessingException(errors: ['subject_value' => "Le role avec le slug {$subjectValue} n'existe pas!"]);
                }
            }
            $row = [
                'id' => (int) $id,
                'name' => $changes['name'] ?? $rule->name,
                'pattern' => $changes['pattern'] ?? $rule->pattern,
                'action' => $changes['action'] ?? $rule->action,
                'effect' => $changes['effect'] ?? $rule->effect,
                'subject_type' => $changes['subject_type'] ?? $rule->subject_type,
                'subject_value' => $changes['subject_value'] ?? $rule->subject_value,
                'subject_param' => $changes['subject_param'] ?? $rule->subject_param,
                'auto_subscribe' => $changes['auto_subscribe'] ?? $rule->auto_subscribe,
            ];
            ChannelRule::fromRow($row);

            if (!$rule->update($changes)) {
                throw new FailedProcessingException();
            }
            return $this->jsonResponse(['success' => true, 'message' => 'La règle de canal a été modifiée.']);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException | FailedProcessingException $exception) {
            return $this->errorResponse($exception);
        }
    }
    public function delete(Request $request)
    {
        $this->requireSuperAdmin();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                ['id'],
                [
                    'id' => 'required|numeric|min:1',
                ]
            );
            $rule = RealtimeChannelRule::find($this->validatedId($body['id']));
            if ($rule === null) {
                throw new NotFoundHttpException();
            }
            if ($rule->isSystem()) {
                throw new GateException("Vous n’êtes pas autorisé à supprimer cette règle");
            }

            $rule->delete();

            return $this->jsonResponse([
                'success' => true,
                'message' => 'La règle de canal a été supprimée.',
            ]);
        } catch (InputErrorException | InvalidCredentianlsException | InvalidArgumentException $exception) {
            return $this->errorResponse($exception);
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
            RealtimeChannelRule::table()->transactionOrThrow(function () use ($data) {
                $baseOnes = RealtimeChannelRule::table()->whereIn('id', $data['ids'])->where('is_system', '=', 0)->delete();
                if (!$baseOnes)
                    throw new FailedProcessingException("La sélection passée n'est pas supprimée!");
            });
            return $this->jsonResponse([
                "success" => true,
                "message" => "La sélection a été supprimée avec succès",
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
            RealtimeChannelRule::table()->transactionOrThrow(function () use ($data, &$newStatus) {
                $baseOne = RealtimeChannelRule::find($data['id']);
                if (!$baseOne)
                    throw new FailedProcessingException("La régle avec l'id({$data['id']}) est introuvable!");
                $newStatus = !$baseOne->enabled;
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
            $body['sort_by'] = "r.$body[sort_by]";
            $body['status'] = match ($body['status']) {
                'active' => 1,
                'inactive' => 0,
                default => null
            };
            $paginated = RealtimeChannelRule::paginate($body);

            if (!$paginated->items()) {
                throw new InputErrorException(
                    errors: [
                        "Aucun canal est trouvé!"
                    ]
                );
            }
            // Debug::pd($paginated->items());

            $rules = array_map(function ($item) {
                $clone = new \stdClass();
                [$channel, $motif] = explode('.', $item->pattern, 2);
                $clone->id = $item->id;
                $clone->name = $item->name;
                $clone->pattern = $item->pattern;
                $clone->motif = $motif;
                $clone->action = $item->action;
                $clone->effect = $item->effect;
                $clone->subject_type = $item->subject_type;
                $clone->subject_value = $item->subject_value;
                $clone->subject_param = $item->subject_param;
                $clone->auto_subscribe = $item->auto_subscribe;
                $clone->enabled = $item->enabled;
                $clone->created_at = $item->created_at ? Date::diffForHumans($item->created_at) : '-';
                $clone->organization_id = $item->organization_id;
                $clone->channel = $item->channel ?? $channel;
                return $clone;
            }, $paginated->items());

            return $this->jsonResponse(data: [
                "data" => $rules,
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
    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Une valeur de règle est invalide.');
        }

        return trim($value) === '' ? null : trim($value);
    }
    private function booleanValue(mixed $value, string $field): bool
    {
        if (in_array($value, [true, 1, '1', 'true'], true)) {
            return true;
        }
        if (in_array($value, [false, 0, '0', 'false'], true)) {
            return false;
        }

        throw new InvalidArgumentException("La valeur du champ {$field} est invalide.");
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
    private function registerCsrf(): void
    {
        $this->csrfManager = new CsrfTokenManager($this->session, 'csrf_token');
    }
}
