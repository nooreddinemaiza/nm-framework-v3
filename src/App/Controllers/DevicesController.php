<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserSession;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\SessionInterface;
use Core\Security\Auth\AuthManager;
use Core\Security\CsrfTokenManager;
use Core\View\ViewFactory;

/**
 * Page "mes appareils connectés" (paramètres du compte) : liste les
 * sessions actives de l'utilisateur (issues de UserSession via le
 * RememberMeStoreInterface branché sur Session) et permet de les révoquer
 * individuellement ou en masse, sans devoir se déconnecter soi-même.
 *
 * Suppose que SessionInterface::setRememberMeStore() a été appelé au
 * bootstrap (voir registerSessionInterface()) ; sans store branché,
 * listActiveDevices() renvoie simplement un tableau vide.
 */
final class DevicesController extends Controller
{
    protected CsrfTokenManager $csrfManager;
    protected array $data = [];

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly AuthManager $auth,
        private readonly SessionInterface $session,
    ) {
        $this->csrfManager = new CsrfTokenManager($this->session, self::TOKEN_NAME);
    }

    public function list(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $this->register_csrf($this->session);

            $post = $request->json();

            $this->validatePost(
                $post,
                [self::TOKEN_NAME],
                [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                ]
            );

            if (!$this->session->isAuthenticated()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            // $this->session->listActiveDevices();

            return $this->jsonResponse(data: [
                "data" => $this->session->listActiveDevices(),
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }
    }

    /**
     * Déconnecte tous les appareils SAUF celui utilisé pour cette requête.
     * Typiquement proposé après un changement de mot de passe ou depuis
     * un bouton "déconnecter mes autres appareils".
     */
    public function revokeOthers(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $this->register_csrf($this->session);

            $post = $request->json();

            $post = $this->validatePost(
                data: $post,
                rules: [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                ]
            );
            if (!$this->auth->check()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            $this->session->revokeOtherDevices();

            return $this->jsonResponse(data: [
                "message" => "Vos autres appareils ont été déconnectés.",
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }

    }
    public function revokeSelection(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $this->register_csrf($this->session);

            $post = $request->json();

            $post = $this->validatePost(
                data: $post,
                rules: [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    'ids' => 'required|array|no_sql|no_html',
                ]
            );
            if (!$this->auth->check()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }

            // Session courante (à ne jamais révoquer par cette voie)
            $token = (string) $this->session->get('_auth.session_token');
            $current = UserSession::findByToken($token);
            $exceptId = (int) ($current?->getKey() ?? 0);
            $revoked = UserSession::revokeTheseFor($this->auth->id(), $post['ids'], $exceptId);
            if (!$revoked) {
                throw new InputErrorException(errors: [
                    'Aucune session est déconnectée!'
                ]);
            }
            return $this->jsonResponse(data: [
                "message" => "Déconnexion de $revoked session(s)",
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }
    }
    public function removeSelection(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $this->register_csrf($this->session);

            $post = $request->json();

            $post = $this->validatePost(
                data: $post,
                rules: [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    'ids' => 'required|array|no_sql|no_html',
                ]
            );
            if (!$this->auth->check()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            // $this->session->listActiveDevices();
            $removed = UserSession::removeTheseFor($this->auth->id(), $post['ids']);
            if (!$removed) {
                throw new InputErrorException(errors: [
                    'Aucune session est déconnectée!'
                ]);

            }
            return $this->jsonResponse(data: [
                "message" => "Suppression de $removed session(s)",
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }
    }
    /**
     * Révoque une session précise par son ID (colonne UserSession::id),
     * sans toucher à la session courante si elle est différente.
     *
     * ATTENTION : cette action expose directement l'ID d'une session à
     * révoquer. Elle DOIT vérifier que la session ciblée appartient bien à
     * l'utilisateur courant avant de la révoquer, pour éviter qu'un
     * utilisateur ne révoque la session d'un autre en devinant un ID —
     * d'où le filtrage sur listActiveDevices() plutôt qu'un appel direct
     * à un éventuel UserSession::find($id)->revoke() non borné à l'utilisateur.
     */
    public function revoke(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $this->register_csrf($this->session);

            $post = $request->json();

            $post = $this->validatePost(
                data: $post,
                rules: [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    'id' => 'required|no_sql|no_html',
                ]
            );
            if (!$this->auth->check()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            // Session courante (à ne jamais révoquer par cette voie)
            $token = (string) $this->session->get('_auth.session_token');
            $current = UserSession::findByToken($token);
            $exceptId = (int) ($current?->getKey() ?? 0);
            if ($current !== null && (string) $current->getAttribute('public_id') === (string) $post['id']) {
                throw new InputErrorException(errors: ['Impossible de déconnecter votre session actuelle!']);
            }

            $count = UserSession::revokeByPublicId($this->auth->id(), (string) $post['id'], $exceptId);

            if ($count === 0) {
                throw new InputErrorException(errors: ['Appareil introuvable.']);
            }

            return $this->jsonResponse(data: [
                "message" => "L'appareil a été déconnecté.",
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }

    }
    public function remove(Request $request)
    {
        try {
            if (!$request->isJson()) {
                return $this->jsonResponse(data: [
                    "errors" => ['La méthode utilisé est non autorisée pour cette requête!'],
                    "success" => false,
                ]);
            }
            $this->register_csrf($this->session);

            $post = $request->json();

            $post = $this->validatePost(
                data: $post,
                rules: [
                    self::TOKEN_NAME => 'required|no_sql|no_html',
                    'id' => 'required|no_sql|no_html',
                ]
            );
            if (!$this->auth->check()) {
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }
            $id = $post['id'];

            $owned = array_filter(
                $this->session->listActiveDevices(),
                static fn(array $device): bool => (string) $device['id'] === (string) $id
            );

            if ($owned === []) {
                throw new InputErrorException(errors: [
                    'Appareil introuvable.'
                ]);
            }

            $device = array_pop($owned);

            if ($device['current']) {
                // Révoquer sa propre session courante = se déconnecter.
                $this->auth->logout();
                return $this->jsonResponse(data: [
                    "sessionExpired" => true,
                ]);
            }

            // On ne connaît ici que l'ID, pas le jeton en clair (jamais stocké
            // tel quel côté serveur) : la révocation ciblée par ID doit donc
            // passer par le modèle, borné à l'utilisateur courant.
            UserSession::where('id', '=', $id)
                ->where('user_id', '=', $this->auth->id())
                ->whereNull('revoked_at')
                ->delete();

            return $this->jsonResponse(data: [
                "message" => "Vos autres appareils ont été déconnectés.",
                "success" => true,
            ]);
        } catch (InputErrorException | InvalidCredentianlsException $e) {
            return $this->jsonResponse(
                [
                    "errors" => $e->getErrors(),
                    "success" => false,
                ]
            );
        }
    }
}