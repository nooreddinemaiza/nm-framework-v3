<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Notification;
use App\Models\NotificationReceiver;
use App\Models\User;
use Core\Debug\Debug;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\CsrfTokenManager;
use Core\Support\Date;
use Core\Support\Json;

/**
 * Boîte de réception de l'utilisateur connecté : liste, badge, lecture,
 * suppression. Toute action porte sur des lignes `notification_receivers`
 * (ids de receivers) et est systématiquement limitée à l'utilisateur de la
 * session.
 */
final class NotificationsController extends Controller
{
    protected const TOKEN_NAME = 'csrf_token';

    public function __construct(
        private readonly \Core\View\ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {}

    /**
     * Dernières notifications + badge (menu déroulant).
     */
    public function news(Request $request)
    {
        try {
            if (!$request->wantsJson()) {
                return $this->jsonResponse(data: [
                    'errors' => ['La méthode utilisé est non autorisée pour cette requête!'],
                    'success' => false,
                ]);
            }
            if (($response = $this->guardJson($request)) !== null) {
                return $response;
            }
            $inbox = Notification::inboxFor($this->session->getUserId());
            return $this->jsonResponse(data: [
                'data' => array_map($this->toItem(...), $inbox['notifications']),
                'unreadCount' => $inbox['unreadCount'],
                'success' => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Marque UNE notification comme lue. `id` = id du receiver.
     */
    public function markAsRead(Request $request)
    {
        try {
            if (($response = $this->guardJson($request)) !== null) {
                return $response;
            }

            $body = $this->validatePost(
                $request->json(),
                ['id'],
                [
                    'id' => 'required|numeric',
                ]
            );

            $receiver = NotificationReceiver::findForUser($body['id'], $this->session->getUserId());

            if (!$receiver) {
                throw new InputErrorException(errors: ['Notification introuvable!']);
            }

            // Idempotent : déjà lue = succès.
            if (!$receiver->markAsRead()) {
                throw new InputErrorException(
                    errors: ['Impossible de marquer la notification comme lue, réessayer plus tard!']
                );
            }

            return $this->jsonResponse(data: ['success' => true]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Sans `ids` : tout marquer comme lu. Avec `ids` : seulement ceux-là.
     */
    public function markBunchAsRead(Request $request)
    {
        try {
            if (($response = $this->guardJson($request)) !== null) {
                return $response;
            }

            $json = $request->json();
            $userId = $this->session->getUserId();

            if (!array_key_exists('ids', $json)) {
                return $this->jsonResponse(data: [
                    'updated' => NotificationReceiver::readAll($userId),
                    'success' => true,
                ]);
            }

            $body = $this->validatePost(
                $json,
                ['ids'],
                [
                    'ids' => 'required|array|min:1|no_sql|no_html',
                ]
            );

            return $this->jsonResponse(data: [
                'updated' => NotificationReceiver::markRead((array) $body['ids'], $userId),
                'success' => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->errorResponse($e);
        }
    }

    public function getUnreadCount()
    {
        try {
            return $this->jsonResponse(data: [
                'data' => Notification::unreadCountFor($this->session->getUserId()),
                'success' => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Page « toutes les notifications » (HTML ou JSON).
     *
     * Filtre de lecture : `status` = all|read|unread. Les anciennes valeurs
     * `sort_by=readed|notreaded` restent acceptées et sont converties en status.
     */
    public function viewAll(Request $request)
    {
        try {
            $body = $request->only(['page', 'perPage', 'search', 'date_from', 'date_to', 'sort_by', 'sort_order', 'status']);

            $body = $this->validatePost(
                data: $body,
                rules: [
                    'page' => 'integer|min:1',
                    'perPage' => 'in:5,10,25,50,100',
                    'search' => 'string|min:3|max:100|no_sql|no_html',
                    'date_from' => 'date',
                    'date_to' => 'date',
                    'sort_by' => 'in:date,readed,all,notreaded',
                    'sort_order' => 'in:ASC,DESC',
                    'status' => 'in:all,read,unread',
                ],
                labels: [
                    'perPage' => 'Le nombre de lignes par page',
                    'search' => 'La recherche',
                    'date_from' => 'La date de début',
                    'date_to' => 'La date de fin',
                    'sort_by' => 'Le tri',
                    'sort_order' => "L'ordre",
                    'status' => 'Le statut',
                ],
                csrf_validate: false
            );

            if ($request->wantsJson()) {
                $this->register_csrf($this->session);
                if (!$this->csrfManager->validateToken($request->header('x-csrf-token'))) {
                    throw new InputErrorException(errors: [
                        'csrf_token' => 'Le jeton CSRF est invalide ou a expiré. Veuillez actualiser la page et réessayer.',
                    ]);
                }
            }

            $status = $body['status'] ?? match ($body['sort_by'] ?? null) {
                'readed' => 'read',
                'notreaded' => 'unread',
                default => 'all',
            };

            $data = Notification::paginateFor(
                userId: $this->session->getUserId(),
                page: isset($body['page']) ? max(1, (int) $body['page']) : 1,
                perPage: isset($body['perPage']) ? min(100, max(1, (int) $body['perPage'])) : 10,
                status: $status,
                sortDir: $body['sort_order'] ?? 'DESC',
                search: trim((string) ($body['search'] ?? '')),
                dateFrom: $body['date_from'] ?? null,
                dateTo: $body['date_to'] ?? null,
            );

            $notifications = array_map($this->toItem(...), $data['data']);

            $this->data = [
                'errors' => $this->data['errors'] ?? [],
                'data' => $notifications,
                'metaData' => $data['meta'],
            ];

            if ($request->wantsJson()) {
                return $this->jsonResponse(data: [
                    'data' => $notifications,
                    'metaData' => $data['meta'],
                    'success' => true,
                ]);
            }

            return $this->view();
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            $this->data = [
                'errors' => $e->getErrors(),
                'success' => false,
            ];

            if ($request->wantsJson()) {
                return $this->jsonResponse(data: [
                    'errors' => $this->data['errors'] ?? [],
                    'data' => null,
                    'metaData' => null,
                    'success' => false,
                ]);
            }

            return $this->view();
        }
    }

    /**
     * Masque une (`id`) ou plusieurs (`ids`) notifications pour l'utilisateur.
     * Ids de receivers, comme partout ailleurs.
     */
    public function remove(Request $request)
    {
        try {
            if (($response = $this->guardJson($request, 'DELETE')) !== null) {
                return $response;
            }

            $body = $this->validatePost(
                $request->json(),
                ['id', 'ids'],
                [
                    'id' => 'numeric',
                    'ids' => 'array',
                ]
            );

            $ids = $body->has('ids')
                ? (array) $body['ids']
                : ($body->has('id') ? [$body['id']] : []);

            if ($ids === []) {
                throw new InputErrorException(errors: ['Aucune notification sélectionnée!']);
            }

            if (NotificationReceiver::dismiss($ids, $this->session->getUserId()) === 0) {
                throw new InputErrorException(errors: ['Aucun résultat est trouvé!']);
            }

            return $this->jsonResponse(data: ['success' => true]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->errorResponse($e);
        }
    }

    public function view()
    {
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);
        $user = $this->requireUser();
        $admin_permissions = $user->effectivePermissions('string');
        $this->data = array_merge([
            'title' => 'Notifications: ' . $this->session->getUserData('name'),
            'csrf_token' => $this->csrfManager->generateToken(),
            'user' => $user->toArray(),
            'navelements' => \App\Helpers\NavbarFactory::navbar($user),
            'admin_permissions' => $admin_permissions,
            'errors' => [],
            'content_name' => 'dashboard.notifications',
        ], ($this->data ?? []));
        $this->session->removeFlash();

        return $this->factory->renderWithLayout('app', 'dashboard', $this->data);
    }

    // ============================================
    // INTERNE
    // ============================================

    /**
     * Garde commune aux endpoints JSON : méthode, session, CSRF.
     * Retourne une réponse d'erreur, ou null si tout est en règle.
     */
    private function guardJson(Request $request, ?string $method = null): mixed
    {
        if (!$request->wantsJson() || ($method !== null && !$request->isMethod($method))) {
            return $this->jsonResponse(data: [
                'errors' => ['La méthode utilisé est non autorisée pour cette requête!'],
                'success' => false,
            ]);
        }

        return null;
    }

    private function errorResponse(InputErrorException|InvalidCredentianlsException $e): mixed
    {
        return $this->jsonResponse([
            'errors' => $e->getErrors(),
            'success' => false,
        ]);
    }

    /**
     * Représentation d'une ligne de boîte de réception pour le front.
     * `id` = id du receiver.
     */
    private function toItem(Notification $notification): \stdClass
    {
        $data = Json::decodeArray($notification->getAttribute('data', []));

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

    private function requireUser(): User
    {
        $userId = $this->session->getUserId();

        if ($userId === null) {
            throw new \RuntimeException('Utilisateur non authentifié.');
        }

        $user = User::find($userId);

        if ($user === null) {
            throw new \RuntimeException('Utilisateur introuvable.');
        }

        return $user;
    }
}
