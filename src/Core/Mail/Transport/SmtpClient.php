<?php

declare(strict_types=1);

namespace Core\Mail\Transport;

use Core\Mail\MailException;

/**
 * Client SMTP minimal, écrit "from scratch" sur un stream socket PHP natif — aucune
 * dépendance externe. Gère :
 *  - connexion en TLS implicite (SSL, port 465) ou explicite (STARTTLS, port 587) ;
 *  - AUTH PLAIN / LOGIN / XOAUTH2 ;
 *  - envoi d'un MimeMessage déjà construit (enveloppe SMTP distincte des en-têtes,
 *    pour un vrai Bcc invisible) ;
 *  - dot-stuffing RFC 5321 §4.5.2.
 *
 * Isolée du reste (Mailer, Mailable...) pour rester testable/mockable indépendamment et
 * pour permettre d'ajouter facilement un nouveau mécanisme d'auth sans toucher au reste
 * du système.
 */
final class SmtpClient
{
    /** @var resource|null */
    private $socket = null;

    public function __construct(private readonly SmtpConfig $config)
    {
    }

    public function send(MimeMessage $message): void
    {
        try {
            $this->connect();
            $this->ehlo();

            if ($this->config->encryption === Encryption::Tls) {
                $this->startTls();
                $this->ehlo(); // Re-EHLO obligatoire après STARTTLS : les capacités annoncées peuvent changer.
            }

            $this->authenticate();
            $this->mailFrom($message->envelopeFrom);

            foreach ($message->envelopeRecipients as $recipient) {
                $this->rcptTo($recipient);
            }

            $this->data($message);
            $this->quit();
        } finally {
            $this->close();
        }
    }

    private function connect(): void
    {
        $scheme  = $this->config->encryption === Encryption::Ssl ? 'ssl' : 'tcp';
        $address = "{$scheme}://{$this->config->host}:{$this->config->port}";

        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => $this->config->verifyPeer,
                'verify_peer_name'  => $this->config->verifyPeer,
                'allow_self_signed' => !$this->config->verifyPeer,
                'SNI_enabled'       => true,
                'peer_name'         => $this->config->host,
            ],
        ]);

        $socket = @stream_socket_client(
            $address,
            $errno,
            $errstr,
            $this->config->connectTimeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if ($socket === false) {
            throw new TransientMailException(
                "Connexion SMTP impossible à [{$this->config->host}:{$this->config->port}] : {$errstr} ({$errno})."
            );
        }

        stream_set_timeout($socket, $this->config->readTimeout);
        $this->socket = $socket;

        $this->readResponse(220);
    }

    private function ehlo(): void
    {
        $this->command('EHLO ' . $this->config->localDomain, 250);
    }

    private function startTls(): void
    {
        $this->command('STARTTLS', 220);

        $method = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;

        if (@stream_socket_enable_crypto($this->socket, true, $method) !== true) {
            throw new MailException('Échec de la négociation TLS (STARTTLS) avec le serveur SMTP.');
        }
    }

    private function authenticate(): void
    {
        match ($this->config->authMethod) {
            AuthMethod::None    => null,
            AuthMethod::Plain   => $this->authPlain(),
            AuthMethod::Login   => $this->authLogin(),
            AuthMethod::XOAuth2 => $this->authXOAuth2(),
        };
    }

    private function authPlain(): void
    {
        $credentials = base64_encode("\0{$this->config->username}\0{$this->config->password}");
        $this->command("AUTH PLAIN {$credentials}", 235);
    }

    private function authLogin(): void
    {
        $this->command('AUTH LOGIN', 334);
        $this->command(base64_encode((string) $this->config->username), 334);
        $this->command(base64_encode((string) $this->config->password), 235);
    }

    private function authXOAuth2(): void
    {
        $tokenProvider = $this->config->tokenProvider
            ?? throw new MailException('AuthMethod::XOAuth2 nécessite un tokenProvider configuré.');

        $token = $tokenProvider->getAccessToken();
        $sasl  = "user={$this->config->username}\1auth=Bearer {$token}\1\1";

        $this->command('AUTH XOAUTH2 ' . base64_encode($sasl), 235);
    }

    private function mailFrom(string $from): void
    {
        $this->command("MAIL FROM:<{$from}>", 250);
    }

    private function rcptTo(string $to): void
    {
        // 251 = "User not local; will forward", accepté par certains relais.
        $this->command("RCPT TO:<{$to}>", [250, 251]);
    }

    private function data(MimeMessage $message): void
    {
        $this->command('DATA', 354);

        $payload = $message->headersAsString() . "\r\n\r\n" . $this->stuffDots($message->body);

        $this->write($payload . "\r\n.");
        $this->readResponse(250);
    }

    private function quit(): void
    {
        try {
            $this->command('QUIT', 221);
        } catch (MailException) {
            // On ferme la connexion dans tous les cas, même si le QUIT échoue.
        }
    }

    /** RFC 5321 §4.5.2 : toute ligne commençant par un point doit être doublée. */
    private function stuffDots(string $body): string
    {
        return preg_replace('/^\./m', '..', $body) ?? $body;
    }

    /**
     * @param int|list<int> $expectedCode
     */
    private function command(string $line, int|array $expectedCode): string
    {
        $this->write($line);

        return $this->readResponse($expectedCode);
    }

    private function write(string $line): void
    {
        if ($this->socket === null) {
            throw new MailException('Connexion SMTP non initialisée.');
        }

        if (@fwrite($this->socket, $line . "\r\n") === false) {
            throw new TransientMailException("Écriture impossible sur le socket SMTP (connexion perdue ?).");
        }
    }

    /**
     * @param int|list<int> $expectedCode
     */
    private function readResponse(int|array $expectedCode): string
    {
        if ($this->socket === null) {
            throw new MailException('Connexion SMTP non initialisée.');
        }

        $expected = is_array($expectedCode) ? $expectedCode : [$expectedCode];
        $lines    = [];
        $code     = 0;

        do {
            $line = fgets($this->socket, 1024);

            if ($line === false) {
                $meta   = stream_get_meta_data($this->socket);
                $reason = ($meta['timed_out'] ?? false) ? 'timeout' : 'connexion fermée par le serveur';

                throw new TransientMailException("Lecture impossible sur le socket SMTP ({$reason}).");
            }

            $lines[] = $line;
            $code    = (int) substr($line, 0, 3);
            $hasMore = isset($line[3]) && $line[3] === '-'; // "250-" => d'autres lignes suivent
        } while ($hasMore);

        if (!in_array($code, $expected, true)) {
            $response = trim($lines[0] ?? '');
            $message  = "Réponse SMTP inattendue : [{$response}] (attendu : " . implode('/', $expected) . ').';

            // Codes 4xx = échec temporaire (retry possible) ; 5xx = échec définitif.
            if ($code >= 400 && $code < 500) {
                throw new TransientMailException($message);
            }

            throw new MailException($message);
        }

        return implode("\n", $lines);
    }

    private function close(): void
    {
        if (is_resource($this->socket)) {
            fclose($this->socket);
        }

        $this->socket = null;
    }
}
