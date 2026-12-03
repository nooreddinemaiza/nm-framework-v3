<?php

declare(strict_types=1);

namespace Core\Security\Auth\TwoFactor;

use Core\Http\SessionInterface;
use Core\Logging\LoggerInterface;
use Core\Mail\MailException;
use Core\Mail\MailerInterface;
use Core\Mail\MailFactory;
use Core\Security\Auth\AuthenticatableInterface;

/**
 * Orchestre la 2FA au moment du login, sur deux méthodes possibles :
 *
 *  - 'totp'  : code généré localement par l'appareil de l'utilisateur
 *              (Google Authenticator...). Ne dépend d'AUCUN service externe —
 *              fonctionne même si le mailing est en panne.
 *  - 'email' : code à usage unique envoyé par e-mail (fallback si le TOTP
 *              n'a pas été configuré/confirmé par l'utilisateur).
 *
 * La méthode utilisée est choisie automatiquement : TOTP si confirmé, sinon
 * e-mail. Un code de récupération TOTP est accepté en toutes circonstances
 * si l'utilisateur a activé le TOTP.
 */
final class TwoFactorAuthenticator
{
    private const SESSION_KEY = 'two_factor_pending';
    private const CODE_LENGTH = 6;
    private const CODE_TTL = 300;  // 5 minutes
    private const MAX_ATTEMPTS = 5;
    private const ATTEMPTS_WINDOW = 900;  // 15 minutes

    public function __construct(
        private readonly SessionInterface $session,
        private readonly TotpVerificationService $totpVerification,
        private readonly ?MailerInterface $mailer = null,
        private readonly ?string $from = null,
    ) {
    }
    public function challenge(AuthenticatableInterface $user, bool $remember = false): void
    {
        $method = $this->resolveMethod($user);

        // $this->session->resetAttempts('two_factor:' . $user->getAuthIdentifier()); 

        $payload = [
            'user_id' => $user->getAuthIdentifier(),
            'method' => $method,
            'remember' => $remember,
        ];
        if (
            $method === 'totp'
            && $user->getTwoFactorMethod() === 'email'
            && !$this->emailAvailable()
        ) {
            $payload['mail_fallback'] = true;
        }
        if ($method === 'email') {
            $code = $this->generateEmailCode();
            $payload['code_hash'] = hash('sha256', $code);
            try {
                $this->sendEmailCode($user, $code);
            } catch (MailException $exception) {
                if (!$this->totpVerification->hasConfirmedTotp($user->getAuthIdentifier())) {
                    throw new TwoFactorUnavailableException(
                        'Le courrier de double authentification n’a pas pu être envoyé et aucun TOTP de secours n’est configuré.',
                        $exception
                    );
                }

                app()->get(LoggerInterface::class)->warning(
                    'Échec du courrier 2FA; repli sur TOTP.',
                    ['user_id' => $user->getAuthIdentifier(), 'exception' => $exception->getMessage()]
                );
                $method = 'totp';
                $payload['method'] = 'totp';
                $payload['mail_fallback'] = true;
                unset($payload['code_hash']);
            }
        }
        // Pour 'totp' : rien à générer ni à envoyer, le code vit côté appareil.

        $this->session->setTemp(self::SESSION_KEY, $payload, self::CODE_TTL);
    }

    /**
     * Méthode active pour la vérification en cours ('totp' | 'email' | null).
     * Utile côté vue pour adapter le message affiché.
     */
    public function method(): ?string
    {
        return $this->session->getTemp(self::SESSION_KEY)['method'] ?? null;
    }

    public function usedMailFallback(): bool
    {
        return (bool) ($this->session->getTemp(self::SESSION_KEY)['mail_fallback'] ?? false);
    }

    public function attempt(string $code): int|string|null
    {
        $pending = $this->session->getTemp(self::SESSION_KEY);

        if ($pending === null) {
            return null;
        }

        $throttle = $this->session->incrementAttempt(
            'two_factor:' . $pending['user_id'],
            self::MAX_ATTEMPTS,
            self::ATTEMPTS_WINDOW
        );
        if ($throttle['blocked']) {
            $this->clear();
            return null;
        }

        $valid = match ($pending['method']) {
            'totp' => $this->totpVerification->verify($pending['user_id'], $code),
            'email' => hash_equals($pending['code_hash'], hash('sha256', trim($code))),
            default => false,
        };

        if (!$valid) {
            return null;
        }

        $this->session->resetAttempts('two_factor:' . $pending['user_id']);

        return $pending['user_id'];
    }


    public function pending(): bool
    {
        return $this->session->getTemp(self::SESSION_KEY) !== null;
    }

    public function pendingUserId(): int|string|null
    {
        return $this->session->getTemp(self::SESSION_KEY)['user_id'] ?? null;
    }
    public function pendingRemember(): int|string|null
    {
        return $this->session->getTemp(self::SESSION_KEY)['remember'] ?? null;
    }

    public function shouldRemember(): bool
    {
        return (bool) ($this->session->getTemp(self::SESSION_KEY)['remember'] ?? false);
    }

    /**
     * Renvoi du code : n'a de sens que pour la méthode e-mail. Sans effet
     * pour le TOTP (le code se régénère de lui-même toutes les 30s).
     */
    public function resend(AuthenticatableInterface $user): void
    {
        if ($this->method() !== 'email') {
            return;
        }

        $this->challenge($user, $this->shouldRemember());
    }

    public function clear(): void
    {
        $this->session->delete('_temp.' . self::SESSION_KEY);
    }

    public function rememberContext(string $ip, ?string $userAgent): void
    {
        $pending = $this->session->getTemp(self::SESSION_KEY);
        if ($pending === null) {
            return;
        }

        $pending['ip'] = $ip;
        $pending['user_agent'] = $userAgent;

        $this->session->setTemp(self::SESSION_KEY, $pending, self::CODE_TTL);
    }

    public function pendingContext(): array
    {
        $pending = $this->session->getTemp(self::SESSION_KEY);

        return [
            'ip' => $pending['ip'] ?? null,
            'user_agent' => $pending['user_agent'] ?? null,
        ];
    }

    private function resolveMethod(AuthenticatableInterface $user): string
    {
        $method = $user->getTwoFactorMethod() ?? 'totp';

        if ($method !== 'email' || $this->emailAvailable()) {
            return $method;
        }

        if ($this->totpVerification->hasConfirmedTotp($user->getAuthIdentifier())) {
            return 'totp';
        }

        throw new TwoFactorUnavailableException(
            'La double authentification par e-mail est indisponible. Configurez une application TOTP avant de vous connecter.'
        );
    }
    private function generateEmailCode(): string
    {
        return str_pad((string) random_int(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);
    }
    private function sendEmailCode(AuthenticatableInterface $user, string $code): void
    {
        if (!$this->emailAvailable()) {
            throw new TwoFactorUnavailableException(
                'Le service de mailing est indisponible pour cette méthode de double authentification.'
            );
        }

        $from = $this->from;
        $mailer = $this->mailer;
        if ($from === null || $mailer === null) {
            throw new TwoFactorUnavailableException(
                'Le service de mailing est indisponible pour cette méthode de double authentification.'
            );
        }

        $mail = MailFactory::make()
            ->from($from)
            ->to($user->getEmail())
            ->subject('Votre code de vérification')
            ->html("<p>Votre code de connexion est : {$code} (valable 5 minutes).</p>")
            ->text("Votre code de connexion est : {$code} (valable 5 minutes).");

        $mailer->send($mail);
    }

    private function emailAvailable(): bool
    {
        return $this->mailer !== null && $this->from !== null && $this->from !== '';
    }
}
