<?php

declare(strict_types=1);

namespace Core\Services\Registry;

final class NativePackageDownloader implements PackageDownloaderInterface
{
    private const USER_AGENT = 'nm-framework-service-installer';
    private const MAX_REDIRECTS = 5;

    public function download(string $url, string $destination, int $maxBytes): void
    {
        $this->assertTrustedUrl($url);
        if ($maxBytes < 1 || $maxBytes > 104857600) {
            throw new \InvalidArgumentException('La taille maximale du paquet est invalide.');
        }

        $stream = @fopen($destination, 'xb');
        if ($stream === false) {
            throw new RegistryTransportException('Impossible de créer le fichier temporaire du paquet.');
        }

        try {
            $currentUrl = $url;
            $visited = [];
            for ($redirect = 0; ; ++$redirect) {
                $this->assertTrustedUrl($currentUrl);
                if (isset($visited[$currentUrl])) {
                    throw new RegistryTransportException('Le téléchargement du paquet contient une boucle de redirection.');
                }
                $visited[$currentUrl] = true;
                if (!ftruncate($stream, 0) || !rewind($stream)) {
                    throw new RegistryTransportException('Impossible de réinitialiser le fichier temporaire du paquet.');
                }

                $location = function_exists('curl_init')
                    ? $this->downloadWithCurl($currentUrl, $stream, $maxBytes)
                    : $this->downloadWithStreams($currentUrl, $stream, $maxBytes);
                if ($location === null) {
                    break;
                }
                if ($redirect >= self::MAX_REDIRECTS) {
                    throw new RegistryTransportException('Le téléchargement du paquet dépasse le nombre maximal de redirections.');
                }
                $currentUrl = $location;
            }
        } catch (\Throwable $exception) {
            fclose($stream);
            if (file_exists($destination) && !unlink($destination)) {
                throw new RegistryTransportException(
                    'Le téléchargement a échoué et son fichier temporaire n’a pas pu être supprimé.',
                    previous: $exception
                );
            }
            throw $exception;
        }

        if (!fclose($stream)) {
            if (file_exists($destination) && !unlink($destination)) {
                throw new RegistryTransportException('Le fichier incomplet du paquet n’a pas pu être supprimé.');
            }
            throw new RegistryTransportException('Impossible de finaliser le fichier temporaire du paquet.');
        }
    }

    /**
     * @param resource $stream
     */
    private function downloadWithCurl(string $url, $stream, int $maxBytes): ?string
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RegistryTransportException('Impossible d’initialiser le téléchargement du paquet.');
        }

        $written = 0;
        $tooLarge = false;
        $status = 0;
        $location = null;
        $options = [
            CURLOPT_HTTPGET => true,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$status, &$location): int {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $matches) === 1) {
                    $status = (int) $matches[1];
                    $location = null;
                } elseif (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, strlen('Location:')));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($stream, $maxBytes, &$written, &$tooLarge, &$status): int {
                $length = strlen($chunk);
                if ($status !== 200) {
                    return $length;
                }
                if ($written + $length > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $offset = 0;
                while ($offset < $length) {
                    $count = fwrite($stream, substr($chunk, $offset));
                    if ($count === false || $count === 0) {
                        return 0;
                    }
                    $offset += $count;
                }
                $written += $length;
                return $length;
            },
        ];
        if (!curl_setopt_array($handle, $options)) {
            throw new RegistryTransportException('Impossible de configurer le téléchargement du paquet.');
        }

        $result = curl_exec($handle);
        $errorNumber = curl_errno($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $effectiveLocation = $location ?? curl_getinfo($handle, CURLINFO_REDIRECT_URL);

        if ($result === false) {
            $message = $tooLarge
                ? 'Le paquet dépasse la taille maximale autorisée.'
                : "Échec du téléchargement du paquet (code {$errorNumber}).";
            throw new RegistryTransportException($message);
        }
        if ($status >= 300 && $status < 400 && is_string($effectiveLocation) && $effectiveLocation !== '') {
            return $effectiveLocation;
        }
        if ($status !== 200) {
            throw new RegistryTransportException("Le serveur du paquet a répondu avec le statut HTTP {$status}.");
        }

        return null;
    }

    /**
     * @param resource $stream
     */
    private function downloadWithStreams(string $url, $stream, int $maxBytes): ?string
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: application/zip\r\nUser-Agent: " . self::USER_AGENT,
                'timeout' => 120,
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
        $source = @fopen($url, 'rb', false, $context);
        if ($source === false) {
            throw new RegistryTransportException('Échec du téléchargement HTTPS du paquet.');
        }

        $status = 0;
        $location = null;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $matches) === 1) {
                $status = (int) $matches[1];
            } elseif (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, strlen('Location:')));
            }
        }
        if ($status >= 300 && $status < 400 && is_string($location) && $location !== '') {
            fclose($source);
            return $location;
        }
        if ($status !== 200) {
            fclose($source);
            throw new RegistryTransportException("Le serveur du paquet a répondu avec le statut HTTP {$status}.");
        }

        $written = 0;
        while (!feof($source)) {
            $chunk = fread($source, 8192);
            if ($chunk === false) {
                fclose($source);
                throw new RegistryTransportException('Échec de lecture du paquet distant.');
            }
            if ($chunk === '') {
                $metadata = stream_get_meta_data($source);
                if (!empty($metadata['timed_out'])) {
                    fclose($source);
                    throw new RegistryTransportException('Le délai de téléchargement du paquet a expiré.');
                }
                continue;
            }
            $written += strlen($chunk);
            if ($written > $maxBytes) {
                fclose($source);
                throw new RegistryTransportException('Le paquet dépasse la taille maximale autorisée.');
            }
            $offset = 0;
            while ($offset < strlen($chunk)) {
                $count = fwrite($stream, substr($chunk, $offset));
                if ($count === false || $count === 0) {
                    fclose($source);
                    throw new RegistryTransportException('Impossible d’écrire le paquet téléchargé.');
                }
                $offset += $count;
            }
        }
        $metadata = stream_get_meta_data($source);
        fclose($source);
        if (!empty($metadata['timed_out'])) {
            throw new RegistryTransportException('Le délai de téléchargement du paquet a expiré.');
        }

        return null;
    }

    private function assertTrustedUrl(string $url): void
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $trustedHost = $host === 'github.com'
            || $host === 'raw.githubusercontent.com'
            || $host === 'codeload.github.com'
            || $host === 'release-assets.githubusercontent.com'
            || $host === 'objects.githubusercontent.com'
            || str_ends_with($host, '.github.io');
        if (!is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !$trustedHost
            || (isset($parts['port']) && $parts['port'] !== 443)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('Le paquet et ses redirections doivent utiliser une URL HTTPS d’un hôte GitHub autorisé.');
        }
    }
}
