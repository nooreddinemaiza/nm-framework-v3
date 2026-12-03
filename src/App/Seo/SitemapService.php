<?php

declare(strict_types=1);

namespace App\Seo;

use Core\Filesystem\FileInterface;
use Core\Http\Response;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

final class SitemapService
{
    private const MANAGED_FILES = [
        'sitemap.xml',
        'robots.txt',
        'sitemap-index.xml',
        'ads.txt',
        'security.txt',
        'humans.txt',
        'manifest.webmanifest',
    ];

    private const MAX_MANAGED_FILE_SIZE = 262144;

    /**
     * @param list<string> $robotsDisallow
     */
    public function __construct(
        private readonly FileInterface $files,
        private readonly SitemapProviderRegistry $providers,
        private readonly string $baseUrl,
        private readonly array $robotsDisallow = ['/dashboard/', '/install/'],
    ) {
        foreach ($this->robotsDisallow as $path) {
            if (!is_string($path) || !str_starts_with($path, '/') || preg_match('/[\r\n]/', $path) === 1) {
                throw new InvalidArgumentException('Chaque chemin robots.txt doit commencer par / et tenir sur une ligne.');
            }
        }
    }

    public function sitemapResponse(): Response
    {
        return new Response($this->sitemap(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function robotsResponse(): Response
    {
        return new Response($this->robotsTxt(), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function sitemap(): string
    {
        if ($this->isManual('sitemap.xml')) {
            return $this->readPublishedFile('sitemap.xml');
        }

        $baseUrl = $this->validatedBaseUrl();
        $entries = [['path' => '/']];
        foreach ($this->providers->entries() as $entry) {
            if (!is_array($entry) || !isset($entry['path']) || !is_string($entry['path'])) {
                throw new \UnexpectedValueException('Une source sitemap a retourné une entrée invalide.');
            }
            $entries[] = $entry;
        }

        $urls = [];
        foreach ($entries as $entry) {
            $path = $entry['path'];
            if (!str_starts_with($path, '/') || str_starts_with($path, '//')
                || preg_match('/[\x00-\x20\x7f<>"\\\\?#]/', $path) === 1) {
                throw new \UnexpectedValueException('Une URL sitemap doit être un chemin relatif absolu valide.');
            }
            $loc = $baseUrl . $path;
            $lastmodTag = null;
            $lastmod = $entry['lastmod'] ?? null;
            if ($lastmod !== null && $lastmod !== '') {
                if (!is_string($lastmod)) {
                    throw new \UnexpectedValueException('La date de modification sitemap doit être une chaîne.');
                }
                $formattedLastmod = (new DateTimeImmutable($lastmod))->format(DATE_W3C);
                $lastmodTag = '<lastmod>' . htmlspecialchars($formattedLastmod, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>';
            }
            if (!isset($urls[$loc]) || ($urls[$loc] === null && $lastmodTag !== null)) {
                $urls[$loc] = $lastmodTag;
            }
        }

        $urlElements = [];
        foreach ($urls as $loc => $lastmodTag) {
            $urlElements[] = '  <url><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
                . ($lastmodTag ?? '')
                . '</url>';
        }
        $content = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
            . implode("\n", $urlElements)
            . "\n</urlset>\n";
        $this->publish('sitemap.xml', $content);

        return $content;
    }

    public function robotsTxt(): string
    {
        if ($this->isManual('robots.txt')) {
            return $this->readPublishedFile('robots.txt');
        }

        $lines = ['User-agent: *'];
        foreach ($this->robotsDisallow as $path) {
            $lines[] = 'Disallow: ' . $path;
        }
        if (trim($this->baseUrl) !== '') {
            $lines[] = 'Sitemap: ' . $this->validatedBaseUrl() . '/sitemap.xml';
        }

        $content = implode("\n", $lines) . "\n";
        $this->publish('robots.txt', $content);

        return $content;
    }

    /**
     * @return list<array{name: string, content: string, mode: string, generated: bool}>
     */
    public function managedFiles(): array
    {
        $files = [];
        foreach (self::MANAGED_FILES as $name) {
            $generated = in_array($name, ['sitemap.xml', 'robots.txt'], true);
            $manual = $generated && $this->isManual($name);
            $needsBaseUrl = $generated
                && !$manual
                && ($name === 'sitemap.xml' || trim($this->baseUrl) !== '')
                && !$this->hasValidBaseUrl();
            $content = $needsBaseUrl ? '' : match ($name) {
                'sitemap.xml' => $this->sitemap(),
                'robots.txt' => $this->robotsTxt(),
                default => $this->files->exists('public', $name)
                    ? $this->files->read('public', $name)
                    : '',
            };
            $files[] = [
                'name' => $name,
                'content' => $content,
                'mode' => $needsBaseUrl
                    ? 'APP_URL requise'
                    : ($generated ? ($manual ? 'Manuel' : 'Automatique') : ($content === '' ? 'Non créé' : 'Manuel')),
                'generated' => $generated,
            ];
        }

        return $files;
    }

    /**
     * @return list<array{id: string, name: string, extension: string, status: string, size: int, modified: string, url: string, generated: bool}>
     */
    public function managedFileRows(): array
    {
        $rows = [];
        foreach ($this->managedFiles() as $file) {
            $name = $file['name'];
            $exists = $this->files->exists('public', $name);
            $modifiedAt = $exists ? filemtime($this->files->getPath('public', $name)) : false;
            $rows[] = [
                'id' => $name,
                'name' => $name,
                'extension' => strtoupper((string) pathinfo($name, PATHINFO_EXTENSION)),
                'status' => $file['mode'],
                'size' => $exists ? $this->files->getSize('public', $name) : 0,
                'modified' => $modifiedAt === false ? '' : date('Y-m-d H:i:s', $modifiedAt),
                'url' => '/' . $name,
                'generated' => $file['generated'],
            ];
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    public function availableManagedFiles(): array
    {
        return array_values(array_filter(
            self::MANAGED_FILES,
            fn(string $name): bool => !in_array($name, ['sitemap.xml', 'robots.txt'], true)
                && !$this->files->exists('public', $name)
        ));
    }

    public function managedFileContent(string $filename): string
    {
        $this->assertManagedFilename($filename);

        if (in_array($filename, ['sitemap.xml', 'robots.txt'], true)
            && !$this->isManual($filename)
            && ($filename === 'sitemap.xml' || trim($this->baseUrl) !== '')
            && !$this->hasValidBaseUrl()) {
            return $this->files->exists('public', $filename)
                ? $this->files->read('public', $filename)
                : '';
        }

        return match ($filename) {
            'sitemap.xml' => $this->sitemap(),
            'robots.txt' => $this->robotsTxt(),
            default => $this->files->exists('public', $filename)
                ? $this->files->read('public', $filename)
                : '',
        };
    }

    public function createManagedFile(string $filename, string $content): void
    {
        $this->assertManagedFilename($filename);
        if (in_array($filename, ['sitemap.xml', 'robots.txt'], true)) {
            throw new InvalidArgumentException('Les fichiers sitemap.xml et robots.txt existent déjà en mode automatique.');
        }
        if ($this->files->exists('public', $filename)) {
            throw new InvalidArgumentException('Ce fichier existe déjà.');
        }

        $this->saveManagedFile($filename, $content);
    }

    public function updateManagedFile(string $filename, string $content): void
    {
        $this->assertManagedFilename($filename);
        if (!in_array($filename, ['sitemap.xml', 'robots.txt'], true) && !$this->files->exists('public', $filename)) {
            throw new InvalidArgumentException('Ce fichier n’existe plus. Actualisez la page avant de continuer.');
        }

        $this->saveManagedFile($filename, $content);
    }

    public function saveManagedFile(string $filename, string $content): void
    {
        $this->assertManagedFilename($filename);
        if (strlen($content) > self::MAX_MANAGED_FILE_SIZE) {
            throw new InvalidArgumentException('Le contenu du fichier dépasse la limite de 256 Ko.');
        }
        if (str_contains($content, "\0")) {
            throw new InvalidArgumentException('Le contenu ne peut pas contenir de caractère nul.');
        }

        $this->files->write('public', $filename, $content);
        if (in_array($filename, ['sitemap.xml', 'robots.txt'], true)) {
            $this->files->write('storage', $this->manualMarker($filename), 'manual');
        }
    }

    public function restoreGeneratedFile(string $filename): void
    {
        if (!in_array($filename, ['sitemap.xml', 'robots.txt'], true)) {
            throw new InvalidArgumentException('Seuls sitemap.xml et robots.txt disposent d’un mode automatique.');
        }

        if ($filename === 'sitemap.xml' || trim($this->baseUrl) !== '') {
            $this->validatedBaseUrl();
        }

        $marker = $this->manualMarker($filename);
        if ($this->files->exists('storage', $marker)) {
            $this->files->delete('storage', $marker);
        }
        if ($filename === 'sitemap.xml') {
            $this->sitemap();
            return;
        }

        $this->robotsTxt();
    }

    public function deleteManagedFile(string $filename): void
    {
        $this->assertManagedFilename($filename);
        if (in_array($filename, ['sitemap.xml', 'robots.txt'], true)) {
            throw new InvalidArgumentException('Les fichiers générés ne peuvent pas être supprimés; restaurez leur génération automatique.');
        }
        if ($this->files->exists('public', $filename)) {
            $this->files->delete('public', $filename);
        }
    }

    public function publicFileResponse(string $filename): Response
    {
        $this->assertManagedFilename($filename);
        if (in_array($filename, ['sitemap.xml', 'robots.txt'], true)) {
            return $filename === 'sitemap.xml' ? $this->sitemapResponse() : $this->robotsResponse();
        }
        if (!$this->files->exists('public', $filename)) {
            return new Response('Not Found', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $contentType = match (pathinfo($filename, PATHINFO_EXTENSION)) {
            'xml' => 'application/xml; charset=UTF-8',
            'webmanifest', 'json' => 'application/manifest+json; charset=UTF-8',
            default => 'text/plain; charset=UTF-8',
        };

        return new Response($this->files->read('public', $filename), 200, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Publie un fichier public de métadonnées géré par ce service.
     */
    public function publish(string $filename, string $content): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9._-]*\.(?:xml|txt|json|webmanifest)$/i', $filename) !== 1) {
            throw new InvalidArgumentException('Le nom du fichier public est invalide.');
        }

        if (!$this->files->exists('public', $filename) || $this->files->read('public', $filename) !== $content) {
            $this->files->write('public', $filename, $content);
        }
    }

    private function isManual(string $filename): bool
    {
        return $this->files->exists('storage', $this->manualMarker($filename));
    }

    private function manualMarker(string $filename): string
    {
        return 'seo/' . $filename . '.manual';
    }

    private function readPublishedFile(string $filename): string
    {
        if (!$this->files->exists('public', $filename)) {
            throw new RuntimeException("Le fichier public {$filename} est introuvable alors que son mode manuel est activé.");
        }

        return $this->files->read('public', $filename);
    }

    private function assertManagedFilename(string $filename): void
    {
        if (!in_array($filename, self::MANAGED_FILES, true)) {
            throw new InvalidArgumentException('Ce fichier ne fait pas partie des fichiers SEO gérés.');
        }
    }

    private function hasValidBaseUrl(): bool
    {
        try {
            $this->validatedBaseUrl();
            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function validatedBaseUrl(): string
    {
        $baseUrl = rtrim(trim($this->baseUrl), '/');
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
        if (!filter_var($baseUrl, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('APP_URL doit contenir une URL publique HTTP ou HTTPS valide pour générer le sitemap.');
        }

        return $baseUrl;
    }
}
