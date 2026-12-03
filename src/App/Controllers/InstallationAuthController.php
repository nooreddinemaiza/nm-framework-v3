<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\Installation\InstallationAccessManager;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;

final class InstallationAuthController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly InstallationAccessManager $access,
        private readonly SessionInterface $session,
    ) {}

    public function redirect(string $url, int $statusCode = 302, array $headers = [], string $prefix = ''): Response
    {
        return parent::redirect($url, $statusCode, $headers, $prefix);
    }

    public function loginView(): Response
    {
        if (!$this->access->canAuthenticate()) {
            throw new NotFoundHttpException();
        }
        if (!$this->access->hasLoginTrigger()) {
            return $this->redirect('/?stat=install');
        }
        if ($this->access->isAuthorized()) {
            return $this->redirect('/install');
        }

        return $this->render();
    }

    public function login(Request $request): Response
    {
        $this->guard();
        try {
            $this->register_csrf($this->session);
            $post = $this->validatePost(
                $request->request->all(),
                ['username', 'password', self::TOKEN_NAME],
                ['username' => 'required|max:120', 'password' => 'required|max:200', self::TOKEN_NAME => 'required'],
                ['username' => 'Le login console', 'password' => 'Le mot de passe console'],
            );

            $this->access->authenticate((string) $post['username'], (string) $post['password'], (string) $request->getClientIp());

            return $this->redirect('/install'); // URL propre : ?stat=install n'est plus nécessaire
        } catch (InputErrorException $e) {
            $this->data['errors'] = $e->getErrors();
        } catch (InvalidCredentianlsException $e) {
            $this->data['alerts'] = ['message' => $e->getErrors()['error'] ?? 'Identifiants invalides.', 'variant' => 'warning'];
        }

        return $this->render(); // jamais de repopulation du mot de passe
    }

    public function logout(Request $request): Response
    {
        $this->register_csrf($this->session);
        $this->validatePost(
            $request->request->all(),
            [self::TOKEN_NAME],
            [self::TOKEN_NAME => 'required'],
        );
        $this->access->revoke();

        return $this->redirect('/?stat=install');
    }

    private function guard(): void
    {
        if (!$this->access->hasLoginTrigger()) {
            throw new NotFoundHttpException();
        }
    }

    private function render(): Response
    {
        $this->register_csrf($this->session, 'token');

        return new Response($this->factory->render('install-login', $this->data + ['title' => 'Authentification console']));
    }
}
