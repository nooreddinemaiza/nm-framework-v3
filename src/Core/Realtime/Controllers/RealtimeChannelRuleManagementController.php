<?php

declare(strict_types=1);

namespace Core\Realtime\Controllers;

use App\Models\RealtimeChannelRule;
use App\Models\User;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Realtime\Access\ChannelRule;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;
use InvalidArgumentException;

final class RealtimeChannelRuleManagementController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {
    }

    public function index(Request $request)
    {
        $user = $this->requireSuperAdmin();
        $rules = $this->ruleRows();

        if ($request->wantsJson()) {
            return $this->jsonResponse(['data' => $rules, 'success' => true]);
        }

        $csrfManager = new CsrfTokenManager($this->session, 'csrf_token');

        return $this->factory->renderWithLayout('app', 'dashboard', [
            'title' => 'Règles des canaux temps réel',
            'csrf_token' => $csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),

            'admin_permissions' => $user->effectivePermissions('string'),
            'errors' => [],
            'content_name' => 'dashboard.realtime-channel-rules',
            'rules' => $rules,
            'activeNavTab' => 'realtime-channel-rules',
            'showHome' => true,
            'breadcrumbs' => [['label' => 'Règles des canaux temps réel']],
        ]);
    }

    public function save(Request $request)
    {
        $this->requireSuperAdmin();
        $this->registerCsrf();

        try {
            $body = $this->validatePost(
                $request->isJson() ? $request->json() : $request->all(),
                [
                    'csrf_token',
                    'id',
                    'name',
                    'pattern',
                    'action',
                    'effect',
                    'subject_type',
                    'subject_value',
                    'subject_param',
                    'auto_subscribe',
                    'enabled',
                ],
                [
                    'csrf_token' => 'required',
                    'id' => 'numeric|min:1',
                    'name' => 'required|string|max:100|no_html',
                    'pattern' => 'required|string|max:128',
                    'action' => 'required|string',
                    'effect' => 'required|string',
                    'subject_type' => 'required|string',
                ]
            );

            $id = $body->has('id') ? $this->validatedId($body['id']) : null;
            $rule = $id === null ? null : RealtimeChannelRule::find($id);
            if ($id !== null && $rule === null) {
                throw new NotFoundHttpException();
            }

            $attributes = [
                'name' => trim((string) $body['name']),
                'pattern' => trim((string) $body['pattern']),
                'action' => trim((string) $body['action']),
                'effect' => trim((string) $body['effect']),
                'subject_type' => trim((string) $body['subject_type']),
                'subject_value' => $this->optionalString($body['subject_value'] ?? null),
                'subject_param' => $this->optionalString($body['subject_param'] ?? null),
                'auto_subscribe' => $this->booleanValue($body['auto_subscribe'] ?? false, 'auto_subscribe') ? 1 : 0,
                'enabled' => $this->booleanValue($body['enabled'] ?? true, 'enabled') ? 1 : 0,
            ];
            if ($attributes['name'] === '') {
                throw new InvalidArgumentException('Le nom de la règle est obligatoire.');
            }

            ChannelRule::fromRow($attributes + ['id' => $id ?? 0]);

            if ($rule === null) {
                RealtimeChannelRule::create($attributes);
                $message = 'La règle de canal a été créée.';
            } else {
                $rule->update($attributes);
                $message = 'La règle de canal a été modifiée.';
            }

            return $this->jsonResponse(['success' => true, 'message' => $message]);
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
                ['csrf_token', 'id'],
                [
                    'csrf_token' => 'required',
                    'id' => 'required|numeric|min:1',
                ]
            );
            $rule = RealtimeChannelRule::find($this->validatedId($body['id']));
            if ($rule === null) {
                throw new NotFoundHttpException();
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

    /**
     * @return list<array<string, mixed>>
     */
    private function ruleRows(): array
    {
        return array_map(
            static fn(RealtimeChannelRule $rule): array => $rule->toArray(),
            RealtimeChannelRule::table()->orderByDesc('id')->get()
        );
    }

    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->hasRole(User::SUPER_SLUG)) {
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
