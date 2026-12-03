<?php

declare(strict_types=1);

namespace App\Services\Installation;

use App\Models\Verification;
use App\Services\Mail;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Http\SessionInterface;
use Core\Mail\MailerInterface;
use Core\Mail\MailFactory;
use Core\Security\Hasher;
use Core\Security\ValidationCodeGenerator;
use Core\Support\Date;

/**
 * Responsabilité unique : générer, envoyer, confirmer, renvoyer et
 * réassigner le code de vérification email utilisé pendant l'étape
 * "mail" de l'assistant d'installation.
 *
 * Stocke le code en base (table `Verification`) une fois la DB prête,
 * sinon dans la session temporaire — et bascule automatiquement entre
 * les deux sans que l'appelant ait à s'en soucier.
 */
final class MailVerificationService
{
    private const VERIFICATION_TYPE = 'MAIL_VEREFICATION';
    private const TTL_SECONDS = 900;
    private const USER_ID = 1;

    public function __construct(
        private readonly EnvironmentInterface $environment,
        private readonly SessionInterface $session,
        private readonly Hasher $hasher,
    ) {
    }

    public function isDatabaseBacked(): bool
    {
        return $this->environment->has('DATABASE_SET') && $this->environment->has('MIGRATION_DONE');
    }

    public function hasPending(): bool
    {
        return $this->pendingEmail() !== null;
    }

    /**
     * Email actuellement en attente de confirmation, ou null si aucune
     * demande n'est active. Nettoie au passage une session obsolète si
     * la base est devenue disponible entre-temps sans ligne active.
     */
    public function pendingEmail(): ?string
    {
        if ($this->isDatabaseBacked()) {
            $verification = Verification::findActiveOne(self::USER_ID, self::VERIFICATION_TYPE);
            if ($verification instanceof Verification) {
                return $verification->extra;
            }
            if ($this->session->hasTemp(self::VERIFICATION_TYPE . '.code_hash')) {
                $this->session->cleanTempData();
            }
            return null;
        }

        return $this->session->hasTemp(self::VERIFICATION_TYPE . '.code_hash')
            ? $this->session->getTemp(self::VERIFICATION_TYPE . '.mail')
            : null;
    }

    /**
     * Génère un code, l'envoie via le mailer de test (pilote pas encore
     * persisté) et le stocke. Utilisé lors de la soumission initiale du
     * formulaire mail, avant que les réglages ne soient sauvegardés.
     *
     * @param array<string, string> $mailSettings réglages bruts soumis, passés à Mail::testMailer()
     */
    public function start(string $fromUsername, string $toEmail, string $driver, array $mailSettings, string $requestedIp): void
    {
        [$code, $hash, $expiresAt] = $this->issueCode();

        $mailManager = Mail::testMailer(driver: $driver, data: $mailSettings);
        $this->dispatch($mailManager, $fromUsername, $toEmail, $code, $expiresAt);

        if ($this->isDatabaseBacked()) {
            $verification = new Verification();
            $verification->type = self::VERIFICATION_TYPE;
            $verification->user_id = self::USER_ID;
            $verification->code_hash = $hash;
            $verification->token_hash = $hash;
            $verification->expires_at = $expiresAt;
            $verification->created_at = date('Y-m-d H:i:s');
            $verification->requested_ip = $requestedIp;
            $verification->extra = $toEmail;
            $verification->save();
        }

        $this->session->setTemp(self::VERIFICATION_TYPE . '.code_hash', $hash, self::TTL_SECONDS);
        $this->session->setTemp(self::VERIFICATION_TYPE . '.mail', $toEmail, self::TTL_SECONDS);
    }

    /**
     * Vérifie le code saisi contre la demande active et la marque comme
     * utilisée si elle est en base.
     */
    public function confirm(string $code): bool
    {
        if ($this->isDatabaseBacked()) {
            $verification = Verification::findActiveOne(self::USER_ID, self::VERIFICATION_TYPE);
            if (!$verification) {
                throw new FailedProcessingException('Aucune demande de vérification active.');
            }
            $verified = $this->hasher->verify($code, $verification->getAttribute('code_hash'));
            if ($verified) {
                $verification->markAsUsed();
            }
            return $verified;
        }

        if (!$this->session->hasTemp(self::VERIFICATION_TYPE . '.code_hash')) {
            throw new FailedProcessingException('Aucune demande de vérification active.');
        }

        return $this->hasher->verify($code, $this->session->getTemp(self::VERIFICATION_TYPE . '.code_hash'));
    }

    /**
     * Régénère et renvoie le code à l'adresse actuellement en attente.
     *
     * @return string l'email auquel le code a été renvoyé
     */
    public function resend(string $fromUsername): string
    {
        $email = $this->pendingEmail();
        if ($email === null) {
            throw new FailedProcessingException('Aucune demande de vérification active.');
        }

        $this->reissue($fromUsername, $email);

        return $email;
    }

    /**
     * Régénère le code et le renvoie à une nouvelle adresse, en
     * remplaçant l'adresse de la demande active.
     */
    public function changeEmail(string $fromUsername, string $newEmail): void
    {
        if (!$this->hasPending()) {
            throw new FailedProcessingException('Aucune demande de vérification active.');
        }

        $this->reissue($fromUsername, $newEmail);
    }

    /**
     * @return array{0: string, 1: string, 2: string} [code, hash, expiresAt]
     */
    private function issueCode(): array
    {
        $generator = new ValidationCodeGenerator();
        $code = $generator->generateNumeric();
        $hash = $this->hasher->hash($code);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . self::TTL_SECONDS . ' seconds'));

        return [$code, $hash, $expiresAt];
    }

    private function dispatch(MailerInterface $mailManager, string $fromUsername, string $toEmail, string $code, string $expiresAt): void
    {
        $email = MailFactory::make()
            ->from($fromUsername)
            ->to($toEmail)
            ->subject('Code de vérification de votre installation')
            ->html(sprintf(
                '<p>Votre code de vérification est <strong>%s</strong>.</p><p>Il expire %s</p>',
                htmlspecialchars($code, ENT_QUOTES, 'UTF-8'),
                Date::diffForHumans($expiresAt)
            ))
            ->text("Votre code de vérification est {$code}. Il expire " . Date::diffForHumans($expiresAt));

        $mailManager->send($email);
    }

    private function reissue(string $fromUsername, string $toEmail): void
    {
        [$code, $hash, $expiresAt] = $this->issueCode();

        if ($this->isDatabaseBacked()) {
            $verification = Verification::findActiveOne(self::USER_ID, self::VERIFICATION_TYPE);
            if (!$verification) {
                throw new FailedProcessingException('Aucune demande de vérification active.');
            }
            $verification->code_hash = $hash;
            $verification->token_hash = $hash;
            $verification->expires_at = $expiresAt;
            $verification->extra = $toEmail;
            if (!$verification->save()) {
                throw new FailedProcessingException('Aucune demande de vérification active.');
            }
        } elseif ($this->session->hasTemp(self::VERIFICATION_TYPE . '.code_hash')) {
            $this->session->setTemp(self::VERIFICATION_TYPE . '.code_hash', $hash, self::TTL_SECONDS);
            $this->session->setTemp(self::VERIFICATION_TYPE . '.mail', $toEmail, self::TTL_SECONDS);
        } else {
            throw new FailedProcessingException('Aucune demande de vérification active.');
        }

        $this->dispatch(new Mail(), $fromUsername, $toEmail, $code, $expiresAt);
    }
}
