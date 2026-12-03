<?php

declare(strict_types=1);

namespace App\Services;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;

/**
 * Responsabilité unique : lire et écrire la configuration du serveur
 * WebSocket (variables REALTIME_* du .env). Partagé par l'assistant
 * d'installation et la page de réglages du tableau de bord.
 *
 * Le service ne démarre ni n'arrête le serveur : le script temps réel
 * lit le .env au démarrage, il faut donc le redémarrer après un changement.
 */
final class WebsocketSettingsService
{
    private const DEFAULT_BIND = 'tcp://127.0.0.1:8081';

    public function __construct(private readonly EnvironmentInterface $environment)
    {
    }

    public function isEnabled(): bool
    {
        return $this->environment->getBool('REALTIME_ON', false);
    }

    public function isConfigured(): bool
    {
        if (!$this->environment->has('REALTIME_TICKET_SECRET') || !$this->environment->has('REALTIME_BIND')) {
            return false;
        }

        $secret = (string) $this->environment->get('REALTIME_TICKET_SECRET', '');
        $bind = (string) $this->environment->get('REALTIME_BIND', '');
        if (
            strlen(trim($secret)) < 32
            || preg_match('#^tcp://(.+):(\d{1,5})$#D', $bind, $matches) !== 1
            || preg_match('/^[A-Za-z0-9.\-:\[\]]+$/D', $matches[1]) !== 1
            || (int) $matches[2] < 1
            || (int) $matches[2] > 65535
        ) {
            return false;
        }

        $rawOrigins = trim((string) $this->environment->get(
            'REALTIME_ALLOWED_ORIGINS',
            $this->environment->get('APP_URL', '')
        ));
        if ($rawOrigins === '') {
            return false;
        }

        foreach (explode(',', $rawOrigins) as $origin) {
            $parts = parse_url(rtrim(trim($origin), '/'));
            if (
                !is_array($parts)
                || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                || empty($parts['host'])
                || isset($parts['path'])
            ) {
                return false;
            }
        }

        return true;
    }

    public function isAvailable(): bool
    {
        return $this->isEnabled() && $this->isConfigured();
    }

    /**
     * Valeurs actuelles, au format des champs du formulaire.
     * Le secret n'est jamais exposé, seulement sa présence.
     *
     * @return array{use_websocket: string, host: string, port: string, allowed_origins: string, public_url: string, has_secret: bool}
     */
    public function current(): array
    {
        [$host, $port] = $this->parseBind((string) $this->environment->get('REALTIME_BIND', self::DEFAULT_BIND));

        return [
            'use_websocket' => $this->isEnabled() ? '1' : '',
            'host' => $host,
            'port' => $port,
            'allowed_origins' => (string) $this->environment->get('REALTIME_ALLOWED_ORIGINS', $this->environment->get('APP_URL', '')),
            'public_url' => (string) $this->environment->get('REALTIME_PUBLIC_URL', ''),
            'has_secret' => $this->environment->has('REALTIME_TICKET_SECRET'),
        ];
    }

    /**
     * Teste si un serveur répond sur l'adresse configurée (connexion TCP, 1 s max).
     * Retourne null si la configuration est absente ou désactivée.
     */
    public function isReachable(): ?bool
    {
        if (!$this->isAvailable()) {
            return null;
        }

        [$host, $port] = $this->parseBind((string) $this->environment->get('REALTIME_BIND'));
        // Une adresse d'écoute « tout » ne se joint pas telle quelle.
        $target = match ($host) {
            '0.0.0.0' => '127.0.0.1',
            '::', '[::]' => '[::1]',
            default => $host,
        };

        $handle = @stream_socket_client("tcp://{$target}:{$port}", $errno, $error, 1.0);
        if ($handle === false) {
            return false;
        }
        fclose($handle);

        return true;
    }

    /**
     * Enregistre la configuration (active le temps réel).
     * Génère le secret de tickets s'il n'existe pas encore, sinon le conserve.
     *
     * @param array<string, string> $values
     */
    public function save(array $values): bool
    {
        $enabled = filter_var($values['use_websocket'] ?? 'false', FILTER_VALIDATE_BOOL) ? 'true' : 'false';
        $settings = ['REALTIME_ON' => $enabled];

        if ($enabled === 'true') {
            $host = trim($values['host'] ?? '');
            $port = trim($values['port'] ?? '');

            if ($host === '' || preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
                throw new FailedProcessingException("L'adresse d'écoute du serveur WebSocket est invalide.");
            }
            if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
                throw new FailedProcessingException('Le port du serveur WebSocket doit être compris entre 1 et 65535.');
            }

            // Origines autorisées : par défaut l'URL de l'application.
            $rawOrigins = trim($values['allowed_origins'] ?? '');
            if ($rawOrigins === '') {
                $rawOrigins = (string) $this->environment->get('APP_URL', '');
            }
            $origins = array_values(array_filter(array_map(
                static fn(string $origin): string => rtrim(trim($origin), '/'),
                explode(',', $rawOrigins)
            )));
            if ($origins === []) {
                throw new FailedProcessingException('Renseignez au moins une origine autorisée.');
            }
            foreach ($origins as $origin) {
                $parts = parse_url($origin);
                if (
                    !is_array($parts)
                    || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
                    || empty($parts['host'])
                    || isset($parts['path'])
                ) {
                    throw new FailedProcessingException("L'origine « {$origin} » est invalide (format attendu : https://exemple.com).");
                }
            }

            $settings += [
                'REALTIME_BIND' => 'tcp://' . $host . ':' . $port,
                'REALTIME_ALLOWED_ORIGINS' => implode(',', $origins),
            ];

            // URL publique utilisée par le navigateur (ex. wss://exemple.com/ws derrière un proxy).
            $publicUrl = trim($values['public_url'] ?? '');
            if ($publicUrl !== '') {
                $scheme = parse_url($publicUrl, PHP_URL_SCHEME);
                if (!in_array($scheme, ['ws', 'wss'], true) || !parse_url($publicUrl, PHP_URL_HOST)) {
                    throw new FailedProcessingException("L'URL publique doit commencer par ws:// ou wss://.");
                }
                $settings['REALTIME_PUBLIC_URL'] = $publicUrl;
            } else {
                $this->environment->deleteKeys(['REALTIME_PUBLIC_URL']);
            }

            if (!$this->environment->has('REALTIME_TICKET_SECRET')) {
                $settings['REALTIME_TICKET_SECRET'] = bin2hex(random_bytes(32));
            }
        }

        $settings += ['WEBSOCKET_SET' => 'true'];

        return $this->environment->merge($settings)->save();
    }

    /**
     * Désactive le temps réel en conservant la configuration et le secret,
     * pour pouvoir le réactiver sans tout ressaisir.
     */
    public function disable(): bool
    {
        return $this->environment->merge(['REALTIME_ON' => 'false', 'WEBSOCKET_SET' => 'true'])->save();
    }

    /**
     * Génère un nouveau secret de tickets. Les tickets en cours deviennent
     * invalides et le serveur doit être redémarré pour le prendre en compte.
     */
    public function regenerateSecret(): bool
    {
        if (!$this->isConfigured()) {
            throw new FailedProcessingException("Configurez d'abord le serveur WebSocket.");
        }

        return $this->environment->set('REALTIME_TICKET_SECRET', bin2hex(random_bytes(32)))->save();
    }

    /**
     * @return array{0: string, 1: string} [hôte, port]
     */
    private function parseBind(string $bind): array
    {
        if (preg_match('#^tcp://(.+):(\d+)$#', $bind, $m) === 1) {
            return [$m[1], $m[2]];
        }

        return ['127.0.0.1', '8081'];
    }
}