<?php

namespace App\Services;

use App\Queue\Jobs\SendMailJob;
use Core\Mail\Mailable;
use Core\Mail\ArrayMailer;
use Core\Mail\LogMailer;
use Core\Mail\MailException;
use Core\Mail\MailerInterface;
use Core\Mail\MailFactory;
use Core\Mail\MailManager;
use Core\Mail\RetryingMailer;
use Core\Mail\SmtpMailer;
use Core\Mail\Transport\SmtpConfig;
use Core\Mail\Transport\AuthMethod;
use Core\Mail\Transport\Encryption;
use Core\Mail\Transport\GoogleOAuthTokenProvider;
use Core\Mail\Transport\MicrosoftOAuthTokenProvider;
use Core\View\ViewFactory;

final class Mail implements MailerInterface
{
    /* ============================================================
     * Couleurs de la charte (modifiez ici pour tout le site)
     * ============================================================ */
    private const COLOR_PRIMARY = '#28a745'; // vert : vérification, bienvenue, succès
    private const COLOR_DANGER  = '#dc2626'; // rouge : action destructive ou sensible
    private const COLOR_INFO    = '#2563eb'; // bleu : information, sécurité, notifications
    private const COLOR_NEUTRAL = '#4b5563'; // gris : notifications génériques

    private ?MailManager $manager = null;
    private bool $mail_on = false;
    private bool $sent = false;

    public function __construct(
        private readonly ?ViewFactory $factory = null,
    ) {
        $this->mail_on = (new Settings\MailSettingsService(app()->environment()))->isEnabled();
        if (!$this->mail_on) {
            return;
        }
        $this->manager = new MailManager(env('MAIL_DRIVER'));
        $this->manager->extend('smtp-gmail', function () use ($factory) {
            $config = SmtpConfig::gmail(
                username: env('GMAIL_USERNAME'),
                appPassword: env('GMAIL_APP_PASSWORD'),
            );
            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $this->manager->extend('smtp-gmail-oauth2', function () use ($factory) {
            $provider = new GoogleOAuthTokenProvider(
                (string) env('GOOGLE_CLIENT_ID'),
                (string) env('GOOGLE_CLIENT_SECRET'),
                (string) env('GOOGLE_REFRESH_TOKEN'),
            );
            $config = SmtpConfig::gmailOAuth2((string) env('GMAIL_USERNAME'), $provider);

            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $this->manager->extend('smtp-outlook-oauth2', function () use ($factory) {
            $provider = new MicrosoftOAuthTokenProvider(
                (string) env('MS_TENANT_ID'),
                (string) env('MS_CLIENT_ID'),
                (string) env('MS_CLIENT_SECRET'),
                (string) env('MS_REFRESH_TOKEN'),
            );
            $config = SmtpConfig::outlookOAuth2((string) env('OUTLOOK_USERNAME'), $provider);

            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $this->manager->extend('smtp-custom', function () use ($factory) {
            $encryption = Encryption::tryFrom((string) env('SMTP_ENCRYPTION', 'tls')) ?? Encryption::Tls;
            $auth = AuthMethod::tryFrom((string) env('SMTP_AUTH', 'plain')) ?? AuthMethod::Plain;
            $config = SmtpConfig::custom(
                host: (string) env('SMTP_HOST'),
                port: (int) env('SMTP_PORT', 587),
                encryption: $encryption,
                authMethod: $auth,
                username: (string) env('SMTP_USERNAME'),
                password: (string) env('SMTP_PASSWORD'),
            );

            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $this->manager->extend('log', fn() => new LogMailer(app()->get(\Core\Logging\LoggerInterface::class), $factory));
        $this->manager->extend('array', fn() => new ArrayMailer());
    }

    public static function userName(): string
    {
        $driver = env('MAIL_DRIVER');
        return match ($driver) {
            'smtp-custom' => 'SMTP_USERNAME',
            'smtp-outlook-oauth2' => 'OUTLOOK_USERNAME',
            'smtp-gmail' => 'GMAIL_USERNAME',
            'smtp-gmail-oauth2' => 'GMAIL_USERNAME',
            default => '',
        };
    }

    public function make(string $from, string $to, string $subject, string $html, string $text)
    {
        return MailFactory::make()
            ->from($from)
            ->to($to)
            ->subject($subject)
            ->html($html)
            ->text($text);
    }

    public function isEnabled(): bool
    {
        return $this->mail_on
            && (new Settings\MailSettingsService(app()->environment()))->isEnabled();
    }

    public function send(Mailable $mailable): void
    {
        if (!$this->isEnabled() || $this->manager === null) {
            throw new MailException("Le service de messagerie n'est pas activé ou sa configuration est incomplète.");
        }

        if (
            app()->get(QueueSettingsService::class)->isEnabled()
            && app()->get(QueueProcessManager::class)->isRunning()
        ) {
            $mailable->build();
            $envelope = $mailable->getEnvelope();
            $attachments = array_map(
                static fn(\Core\Mail\Attachment $attachment): array => [
                    'path' => $attachment->path,
                    'name' => $attachment->getName(),
                    'mime_type' => $attachment->getMimeType(),
                ],
                $mailable->getAttachments(),
            );

            app()->get(\Core\Queue\QueueManager::class)->dispatch(new SendMailJob(
                from: $envelope->from,
                to: $envelope->to,
                cc: $envelope->cc,
                bcc: $envelope->bcc,
                replyTo: $envelope->replyTo,
                subject: $envelope->subject,
                html: $mailable->renderHtml($this->factory),
                text: $mailable->getTextBody(),
                attachments: $attachments,
            ));

            return;
        }

        $this->sendNow($mailable);
    }

    public function sendNow(Mailable $mailable): void
    {
        if (!$this->isEnabled() || $this->manager === null) {
            throw new MailException("Le service de messagerie n'est pas activé ou sa configuration est incomplète.");
        }

        $this->manager->send($mailable);
    }

    /* ============================================================
     * Gabarit commun et briques réutilisables
     * ============================================================ */

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function greeting(?string $userName): string
    {
        return $userName ? 'Bonjour ' . $this->e($userName) . ',' : 'Bonjour,';
    }

    private function baseLayout(string $title, string $accent, string $bodyHtml, string $footerHtml): string
    {
        $accent = $this->e($accent);
        $title = $this->e($title);

        return '<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<title>' . $title . '</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f3f4f6;padding:32px 16px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border-radius:12px;overflow:hidden;">
<tr><td style="background-color:' . $accent . ';padding:28px 32px;text-align:center;">
<h1 style="margin:0;font-size:20px;font-weight:600;line-height:1.3;color:#ffffff;">' . $title . '</h1>
</td></tr>
<tr><td style="padding:32px;font-size:15px;line-height:1.6;color:#1f2937;">
' . $bodyHtml . '
</td></tr>
<tr><td style="padding:20px 32px;background-color:#f9fafb;border-top:1px solid #e5e7eb;font-size:12px;line-height:1.5;color:#6b7280;text-align:center;">
' . $footerHtml . '
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>';
    }

    private function paragraph(string $html, string $margin = '0 0 16px'): string
    {
        return '<p style="margin:' . $margin . ';">' . $html . '</p>';
    }

    private function codeBlock(string $secret, string $accent): string
    {
        return '<div style="margin:16px 0;text-align:center;">'
            . '<span style="display:inline-block;padding:14px 24px;background-color:#f3f4f6;border:1px dashed ' . $this->e($accent) . ';border-radius:8px;font-family:Menlo,Consolas,\'Courier New\',monospace;font-size:28px;font-weight:700;letter-spacing:6px;color:#111827;">'
            . $this->e($secret)
            . '</span></div>';
    }

    private function button(string $url, string $label, string $accent): string
    {
        return '<div style="text-align:center;margin:8px 0;">'
            . '<a href="' . $this->e($url) . '" style="display:inline-block;padding:12px 28px;background-color:' . $this->e($accent) . ';color:#ffffff;text-decoration:none;font-weight:600;border-radius:8px;">' . $this->e($label) . '</a>'
            . '</div>';
    }

    private function fallbackLink(string $url): string
    {
        return '<p style="margin:16px 0 0;font-size:12px;color:#6b7280;text-align:center;word-break:break-all;">'
            . 'Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>'
            . $this->e($url)
            . '</p>';
    }

    /** @param string[] $items Contenu HTML déjà échappé */
    private function notice(array $items, string $title = 'Informations importantes'): string
    {
        $lis = implode('', array_map(
            static fn(string $item): string => '<li style="margin:4px 0;">' . $item . '</li>',
            $items,
        ));

        return '<div style="margin-top:24px;padding:14px 16px;background-color:#f9fafb;border-left:3px solid #9ca3af;border-radius:4px;font-size:13px;line-height:1.5;color:#4b5563;">'
            . '<p style="margin:0 0 6px;font-weight:600;">' . $this->e($title) . '</p>'
            . '<ul style="margin:0;padding-left:18px;">' . $lis . '</ul>'
            . '</div>';
    }

    private function footer(string $email, string $note = 'Si vous rencontrez des difficultés, contactez notre support technique.'): string
    {
        return 'Cet email a été envoyé automatiquement à <strong>' . $this->e($email) . '</strong>.<br>'
            . $this->e($note);
    }

    /* ============================================================
     * Mails existants (signatures inchangées)
     * ============================================================ */

    public function verifyMe(string $email, string $secret, ?string $verificationUrl = null, ?string $userName = null): string
    {
        $accent = self::COLOR_PRIMARY;
        $link = $verificationUrl ?: '#';

        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph('Pour activer votre compte, confirmez votre adresse <strong>' . $this->e($email) . '</strong>.', '0 0 24px')
            . $this->button($link, 'Vérifier mon adresse', $accent)
            . $this->fallbackLink($link)
            . $this->paragraph('Ou saisissez ce code sur la page de vérification :', '28px 0 0')
            . $this->codeBlock($secret, $accent)
            . $this->notice([
                'Le lien et le code sont valables pendant <strong>15 minutes</strong>.',
                'Ils ne peuvent être utilisés qu\'<strong>une seule fois</strong>.',
                'Gardez ces informations confidentielles.',
                'Si vous n\'avez pas demandé cette vérification, ignorez cet email.',
            ]);

        return $this->baseLayout('Vérification de votre adresse email', $accent, $body, $this->footer($email));
    }

    public function desactivateCode(string $email, string $secret, ?string $userName = null): string
    {
        $accent = self::COLOR_DANGER;

        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph('Vous avez demandé la désactivation de votre compte. Pour confirmer, saisissez le code ci-dessous dans le formulaire.', '0 0 24px')
            . $this->codeBlock($secret, $accent)
            . '<p style="margin:12px 0 0;text-align:center;font-size:13px;color:#6b7280;">Saisissez ce code dans le champ prévu, puis cliquez sur « Vérifier ».</p>'
            . $this->notice([
                'Le code est valable pendant <strong>10 minutes</strong>.',
                'Il ne peut être utilisé qu\'<strong>une seule fois</strong>.',
                'Gardez ce code confidentiel.',
                'Si vous n\'êtes pas à l\'origine de cette demande, changez immédiatement votre mot de passe.',
            ]);

        return $this->baseLayout('Confirmation de désactivation', $accent, $body, $this->footer($email));
    }

    public function code(
        string $email,
        string $secret,
        ?string $userName = null,
        string $title = 'Code de vérification',
        string $intro = 'Veuillez saisir le code ci-dessous dans le formulaire',
        string $headerColor = self::COLOR_PRIMARY,
        string $footerNote = 'Si vous rencontrez des difficultés, contactez notre support technique.'
    ): string {
        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph($this->e($intro), '0 0 24px')
            . $this->codeBlock($secret, $headerColor)
            . '<p style="margin:12px 0 0;text-align:center;font-size:13px;color:#6b7280;">Saisissez ce code dans le champ prévu, puis cliquez sur « Vérifier ».</p>'
            . $this->notice([
                'Le code est valable pendant <strong>10 minutes</strong>.',
                'Il ne peut être utilisé qu\'<strong>une seule fois</strong>.',
                'Gardez ce code confidentiel.',
                'Si vous n\'avez pas demandé cette vérification, ignorez cet email.',
            ]);

        return $this->baseLayout($title, $headerColor, $body, $this->footer($email, $footerNote));
    }

    /* ============================================================
     * Nouveaux mails
     * ============================================================ */

    /** Bienvenue, envoyé après une vérification réussie. */
    public function welcome(string $email, ?string $userName, string $loginUrl): string
    {
        $accent = self::COLOR_PRIMARY;

        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph('Votre adresse <strong>' . $this->e($email) . '</strong> est confirmée, et votre compte est prêt à être utilisé.', '0 0 24px')
            . $this->button($loginUrl, 'Accéder à mon compte', $accent)
            . $this->fallbackLink($loginUrl)
            . $this->paragraph('Si vous avez besoin d\'aide pour démarrer, notre support technique est à votre disposition.', '28px 0 0');

        return $this->baseLayout('Bienvenue', $accent, $body, $this->footer($email));
    }

    /** Réinitialisation du mot de passe, avec lien et code (comme verifyMe). */
    public function passwordReset(string $email, string $resetUrl, string $secret, ?string $userName = null): string
    {
        $accent = self::COLOR_INFO;

        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph('Vous avez demandé la réinitialisation du mot de passe de votre compte <strong>' . $this->e($email) . '</strong>.', '0 0 24px');

        if ($resetUrl !== '') {
            $body .= $this->button($resetUrl, 'Définir un nouveau mot de passe', $accent)
                . $this->fallbackLink($resetUrl);
        }

        $body .= $this->paragraph(
            $resetUrl !== ''
                ? 'Ou saisissez ce code sur la page de réinitialisation :'
                : 'Saisissez ce code sur la page de réinitialisation :',
            '28px 0 0'
        )
            . $this->codeBlock($secret, $accent)
            . $this->notice([
                'Le code est valable pendant <strong>10 minutes</strong>.',
                'Il ne peut être utilisé qu\'<strong>une seule fois</strong>.',
                'Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet email : votre mot de passe actuel reste valide.',
            ]);

        return $this->baseLayout('Réinitialisation du mot de passe', $accent, $body, $this->footer($email));
    }

    /** Confirmation d'un changement d'adresse email, envoyée à la nouvelle adresse. */
    public function emailChangeConfirm(
        string $oldEmail,
        string $newEmail,
        string $secret,
        string $confirmUrl,
        ?string $userName = null
    ): string {
        $accent = self::COLOR_INFO;

        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph(
                'Vous avez demandé à remplacer l\'adresse de votre compte <strong>' . $this->e($oldEmail)
                . '</strong> par <strong>' . $this->e($newEmail) . '</strong>. Confirmez ce changement pour l\'appliquer.',
                '0 0 24px'
            )
            . $this->button($confirmUrl, 'Confirmer le changement', $accent)
            . $this->fallbackLink($confirmUrl)
            . $this->paragraph('Ou saisissez ce code :', '28px 0 0')
            . $this->codeBlock($secret, $accent)
            . $this->notice([
                'Le lien et le code sont valables pendant <strong>15 minutes</strong>.',
                'Tant que ce changement n\'est pas confirmé, votre adresse actuelle reste active.',
                'Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet email.',
            ]);

        return $this->baseLayout('Confirmation du changement d\'adresse', $accent, $body, $this->footer($newEmail));
    }

    /** Alerte de sécurité : connexion depuis un appareil ou un lieu inhabituel. */
    public function newLoginAlert(
        string $email,
        string $device,
        string $location,
        string $when,
        ?string $userName = null,
        ?string $securityUrl = null
    ): string {
        $accent = self::COLOR_INFO;

        $rows = [
            ['Appareil', $device],
            ['Lieu approximatif', $location],
            ['Date et heure', $when],
        ];
        $cells = implode('', array_map(
            fn(array $row): string => '<tr>'
                . '<td style="padding:8px 0;color:#6b7280;font-size:13px;width:40%;">' . $this->e($row[0]) . '</td>'
                . '<td style="padding:8px 0;font-size:14px;color:#111827;">' . $this->e($row[1]) . '</td>'
                . '</tr>',
            $rows,
        ));

        $details = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0 0;border-top:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb;">'
            . $cells
            . '</table>';

        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph('Une nouvelle connexion à votre compte <strong>' . $this->e($email) . '</strong> vient d\'être détectée.', '0 0 8px')
            . $details
            . $this->paragraph('Si c\'est bien vous, vous n\'avez rien à faire.', '24px 0 0')
            . ($securityUrl ? $this->button($securityUrl, 'Ce n\'est pas moi', self::COLOR_DANGER) : '')
            . $this->notice([
                'Si ce n\'est pas vous, changez immédiatement votre mot de passe.',
                'Révoquez les sessions inconnues depuis les paramètres de sécurité.',
            ], 'Conseils de sécurité');

        return $this->baseLayout('Nouvelle connexion détectée', $accent, $body, $this->footer($email));
    }

    /** Confirmation qu'une désactivation de compte a bien été effectuée. */
    public function deactivationDone(string $email, ?string $userName = null, ?string $reactivateUrl = null): string
    {
        $accent = self::COLOR_NEUTRAL;

        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph('Votre compte <strong>' . $this->e($email) . '</strong> a bien été désactivé. Vous ne pouvez plus vous connecter.', '0 0 24px')
            . ($reactivateUrl
                ? $this->button($reactivateUrl, 'Réactiver mon compte', self::COLOR_PRIMARY) . $this->fallbackLink($reactivateUrl)
                : '')
            . $this->notice([
                'Vos données sont conservées pendant une durée limitée, puis supprimées définitivement.',
                'Si vous n\'êtes pas à l\'origine de cette désactivation, contactez immédiatement notre support.',
            ]);

        return $this->baseLayout('Compte désactivé', $accent, $body, $this->footer($email));
    }

    /**
     * Notification générique : titre, message libre et bouton optionnel.
     * Le message accepte des sauts de ligne (ils deviennent des <br>).
     */
    public function notification(
        string $email,
        string $title,
        string $message,
        ?string $userName = null,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        string $accent = self::COLOR_NEUTRAL
    ): string {
        $body = $this->paragraph($this->greeting($userName))
            . $this->paragraph(nl2br($this->e($message)), $actionUrl ? '0 0 24px' : '0');

        if ($actionUrl) {
            $body .= $this->button($actionUrl, $actionLabel ?? 'Voir les détails', $accent)
                . $this->fallbackLink($actionUrl);
        }

        return $this->baseLayout($title, $accent, $body, $this->footer($email));
    }

    /* ============================================================
     * Test de configuration
     * ============================================================ */

    public static function testMailer(
        string $driver,
        array $data,
        ?ViewFactory $factory = null,
    ): MailManager {
        $manager = new MailManager($driver);
        $manager->extend('smtp-gmail', function () use ($factory, $data) {
            $config = SmtpConfig::gmail(
                username: $data['mail_username'],
                appPassword: $data['mail_password'],
            );
            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $manager->extend('smtp-gmail-oauth2', function () use ($factory, $data) {
            $provider = new GoogleOAuthTokenProvider(
                (string) $data['client_id'],
                (string) $data['client_secret'],
                (string) $data['refresh_token'],
            );
            $config = SmtpConfig::gmailOAuth2((string) $data['mail_username'], $provider);
            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $manager->extend('smtp-outlook-oauth2', function () use ($factory, $data) {
            $provider = new MicrosoftOAuthTokenProvider(
                (string) $data['tenant_id'],
                (string) $data['client_id'],
                (string) $data['client_secret'],
                (string) $data['refresh_token'],
            );
            $config = SmtpConfig::outlookOAuth2((string) $data['mail_username'], $provider);

            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $manager->extend('smtp-custom', function () use ($factory, $data) {
            $encryption = Encryption::tryFrom((string) $data['encryption']) ?? Encryption::Tls;
            $auth = AuthMethod::tryFrom((string) $data['auth']) ?? AuthMethod::Plain;
            $config = SmtpConfig::custom(
                host: (string) $data['host'],
                port: (int) ($data['port'] ?? 587),
                encryption: $encryption,
                authMethod: $auth,
                username: (string) $data['mail_username'],
                password: (string) $data['mail_password'],
            );

            return new RetryingMailer(new SmtpMailer($config, $factory), maxAttempts: 3);
        });
        $manager->extend('log', fn() => new LogMailer(app()->get(\Core\Logging\LoggerInterface::class), $factory));
        $manager->extend('array', fn() => new ArrayMailer());

        return $manager;
    }
}