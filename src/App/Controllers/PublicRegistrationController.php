<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\Group;
use App\Models\PublicRegistrationAttempt;
use App\Services\GroupInvitationService;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\View\ViewFactory;
use Throwable;

final class PublicRegistrationController extends Controller
{
    private const PUBLIC_REGISTRATION_MAX_CREATIONS = 3;
    private const PUBLIC_REGISTRATION_MAX_ATTEMPTS = 10;
    private const PUBLIC_REGISTRATION_ATTEMPTS_WINDOW = 3600;

    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
        private readonly GroupInvitationService $service,
    ) {}

    public function view(): Response
    {
        $group = $this->configuredGroup();
        if ($group === null) {
            throw new NotFoundHttpException();
        }

        $this->register_csrf($this->session, 'token');
        return new Response($this->factory->render('public.register', [
            'title' => 'Créer un compte',
            'csrf_token' => $this->csrfManager->generateToken(),
            'success' => false,
            'errors' => [],
            'old' => [],
        ]));
    }

    public function register(Request $request): Response
    {
        $group = $this->configuredGroup();
        if ($group === null) {
            throw new NotFoundHttpException();
        }

        $raw = $request->isJson() ? $request->json() : $request->all();
        $this->register_csrf($this->session, 'token');
        $ip = $request->getClientIp() ?? '0.0.0.0';
        $email = mb_strtolower(trim((string) ($raw['email'] ?? '')));

        try {
            $recentCreations = PublicRegistrationAttempt::countSuccessfulByIp(
                $ip,
                (int) (self::PUBLIC_REGISTRATION_ATTEMPTS_WINDOW / 60),
            );
            if ($recentCreations >= self::PUBLIC_REGISTRATION_MAX_CREATIONS) {
                throw new InvalidCredentianlsException(errors: [
                    'form' => 'Trop de comptes créés depuis cette adresse. Réessayez dans une heure.',
                ]);
            }

            $recentAttempts = PublicRegistrationAttempt::countRecentByIp(
                $ip,
                (int) (self::PUBLIC_REGISTRATION_ATTEMPTS_WINDOW / 60),
            );
            if ($recentAttempts >= self::PUBLIC_REGISTRATION_MAX_ATTEMPTS) {
                throw new InvalidCredentianlsException(errors: [
                    'form' => 'Trop de tentatives depuis cette adresse. Réessayez dans une heure.',
                ]);
            }

            $data = $this->validatePost(
                $raw,
                ['csrf_token', 'name', 'email', 'password', 'password_confirmation'],
                [
                    'csrf_token' => 'required',
                    'name' => 'required|min:3|max:120|not_in:admin,administrateur,administrator,root,superuser,webmaster,moderator,manager,director,owner,founder,developer|no_sql|no_html',
                    'email' => 'required|max:120|email|no_sql|no_html',
                    'password' => 'required|min:8|max:200|no_sql|no_html',
                    'password_confirmation' => 'required',
                ],
            );
            if ((string) $data['password'] !== (string) $data['password_confirmation']) {
                throw new InputErrorException(errors: ['password_confirmation' => 'Les mots de passe ne correspondent pas.']);
            }

            $user = $this->service->registerPublicAccount($group, [
                'name' => (string) $data['name'],
                'email' => (string) $data['email'],
                'password' => (string) $data['password'],
            ]);
            PublicRegistrationAttempt::record(
                $ip,
                (string) $data['email'],
                true,
                null,
                (int) $user->getKey(),
            );

            return new Response($this->factory->render('public.register', [
                'title' => 'Compte créé',
                'csrf_token' => $this->csrfManager->generateToken(),
                'success' => true,
                'errors' => [],
                'old' => [],
            ]));
        } catch (InputErrorException | InvalidCredentianlsException $exception) {
            PublicRegistrationAttempt::record(
                $ip,
                $email,
                false,
                $exception::class,
            );
            $errors = $exception->getErrors() ?: ['form' => $exception->getMessage()];
        } catch (Throwable $exception) {
            PublicRegistrationAttempt::record(
                $ip,
                $email,
                false,
                $exception::class,
            );
            $errors = ['form' => $exception->getMessage()];
        }

        return new Response($this->factory->render('public.register', [
            'title' => 'Créer un compte',
            'csrf_token' => $this->csrfManager->generateToken(),
            'success' => false,
            'errors' => $errors,
            'old' => [
                'name' => (string) ($raw['name'] ?? ''),
                'email' => $email,
            ],
        ]));
    }

    private function configuredGroup(): ?Group
    {
        if (!app()->environment()->getBool('PUBLIC_REGISTRATION_ENABLED', false)) {
            return null;
        }

        $groupId = (int) app()->environment()->get('PUBLIC_REGISTRATION_GROUP_ID', 0);
        return $groupId > 0 ? Group::find($groupId) : null;
    }
}
