<?php

declare(strict_types=1);

namespace Core\Services\Registry;

final class NativeRegistryHttpClient implements RegistryHttpClientInterface
{
    public function __construct(
        private readonly int $timeoutSeconds = 10,
        private readonly int $maxResponseBytes = 1048576,
        private readonly string $userAgent = 'nm-framework-service-registry',
    ) {
        if ($timeoutSeconds < 1 || $timeoutSeconds > 60) {
            throw new \InvalidArgumentException('Le délai HTTP doit être compris entre 1 et 60 secondes.');
        }
        if ($maxResponseBytes < 1024 || $maxResponseBytes > 10485760) {
            throw new \InvalidArgumentException('La taille maximale de réponse HTTP est invalide.');
        }
    }

    public function get(string $url, array $headers = []): RegistryHttpResponse
    {
        $this->assertHttpsUrl($url);
        $headerLines = ['Accept: application/json', 'User-Agent: ' . $this->userAgent];
        foreach ($headers as $name => $value) {
            if (!preg_match('/^[A-Za-z0-9-]+$/', $name)
                || preg_match('/[\r\n\x00-\x1F\x7F]/', $value) === 1) {
                throw new \InvalidArgumentException('Un en-tête HTTP du registre est invalide.');
            }
            $headerLines[] = $name . ': ' . $value;
        }

        if (function_exists('curl_init')) {
            return $this->getWithCurl($url, $headerLines);
        }

        return $this->getWithStreams($url, $headerLines);
    }

    private function getWithCurl(string $url, array $headerLines): RegistryHttpResponse
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RegistryTransportException('Impossible d’initialiser le transport HTTP du registre.');
        }

        $body = '';
        $status = 0;
        $responseHeaders = [];
        $tooLarge = false;
        $options = [
            CURLOPT_HTTPGET => true,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeoutSeconds),
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$status, &$responseHeaders): int {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $matches) === 1) {
                    $status = (int) $matches[1];
                    $responseHeaders = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > $this->maxResponseBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ];

        if (!curl_setopt_array($handle, $options)) {
            throw new RegistryTransportException('Impossible de configurer le transport HTTP du registre.');
        }

        $result = curl_exec($handle);
        $errorNumber = curl_errno($handle);

        if ($result === false) {
            $message = $tooLarge
                ? 'La réponse du registre dépasse la taille maximale autorisée.'
                : "Échec de transport HTTP du registre (code {$errorNumber}).";
            throw new RegistryTransportException($message);
        }

        return new RegistryHttpResponse($status, $body, $responseHeaders);
    }

    private function getWithStreams(string $url, array $headerLines): RegistryHttpResponse
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headerLines),
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);
        $stream = @fopen($url, 'rb', false, $context);
        if ($stream === false) {
            throw new RegistryTransportException('Échec de transport HTTP du registre.');
        }

        $body = stream_get_contents($stream, $this->maxResponseBytes + 1);
        $metadata = stream_get_meta_data($stream);
        fclose($stream);
        if ($body === false || strlen($body) > $this->maxResponseBytes) {
            throw new RegistryTransportException('La réponse du registre dépasse la taille maximale autorisée.');
        }
        if (!empty($metadata['timed_out'])) {
            throw new RegistryTransportException('Le délai de transport HTTP du registre a expiré.');
        }

        $status = 0;
        $responseHeaders = [];
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $matches) === 1) {
                $status = (int) $matches[1];
                $responseHeaders = [];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $responseHeaders[strtolower(trim($name))] = trim($value);
            }
        }

        return new RegistryHttpResponse($status, $body, $responseHeaders);
    }

    private function assertHttpsUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('Le registre doit utiliser une URL HTTPS valide.');
        }
    }
}
