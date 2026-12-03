<?php

declare(strict_types=1);

namespace App\Controllers\Realtime;

use App\Models\User;
use Core\Exceptions\Http\{
    FailedProcessingException,
    GateException,
    NotFoundHttpException
};
use Core\Http\JsonResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Realtime\Models\RealtimeOrganization;
use Core\Security\Auth\AuthenticatableInterface;
use App\Services\WebsocketSettingsService;

final class TicketManager implements \Core\Realtime\Access\TicketProviderInterface
{
    public function ticket(Request $request): Response
    {
        try {
            if (!(new WebsocketSettingsService(app()->environment()))->isAvailable()) {
                throw new GateException("Le service temps réel n'est pas activé ou correctement configuré.");
            }
            if (!$request->isJson()) {
                return new JsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ], statusCode: 415);
            }

            $userId = app()->session()->getUserId();
            if (!$userId) {
                throw new GateException('Vous n’êtes pas autorisé à souscrire aux cannaux temps réel');
            }

            // Seule l'organisation valide le ticket : au moins une organisation active.
            // Les canaux réels (et leurs deny) sont décidés ensuite par le RuleEngine.
            if (!$this->canConnect((int) $userId)) {
                throw new GateException('Aucun canal temps réel est trouvé!');
            }

            $tickets = app()->get('realtimeTicket');
            $response = new JsonResponse([
                'ticket' => $tickets->issue($userId, 'ws'),
            ]);
            $response->setNoCache();

            return $response;
        } catch (\Throwable $th) {
            return $this->errorResponse($th);
        }
    }

    public function canConnect(int $userId): bool
    {
        return User::find($userId) !== null && RealtimeOrganization::hasActive();
    }

    public function memberships(int|AuthenticatableInterface $user): array
    {
        if (!$user instanceof User) {
            $user = User::find($user);
        }

        if ($user === null) {
            return ['groups' => [], 'roles' => [], 'role_ids' => []];
        }

        $roles = $user->roleSlugs(withId: true);

        return [
            'groups' => array_map('strval', $user->groupIds()),
            'roles' => array_map('strval', array_column($roles, 'slug')),
            'role_ids' => array_map('strval', array_column($roles, 'id')),
        ];
    }

    private function errorResponse(\Throwable $exception): Response
    {
        // Seules les erreurs métier exposent leur message ; le reste (SQL, bug...) est journalisé
        // côté serveur et remplacé par un message générique.
        if (
            !(
                $exception instanceof FailedProcessingException ||
                $exception instanceof GateException ||
                $exception instanceof NotFoundHttpException
            )
        ) {
            error_log(sprintf(
                '[realtime] émission de ticket : %s : %s (%s:%d)',
                    $exception::class,
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine()
            ));

            return new JsonResponse(['success' => false, 'errors' => ['Erreur interne.']], 500);
        }

        $errors = $exception->getErrors() ?: $exception->getMessage();
        $statusCode = method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 401;

        return new JsonResponse(['success' => false, 'errors' => $errors], $statusCode);
    }
}