<?php

declare(strict_types=1);

namespace Core\Support\Asset;

use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Http\Request;
use Core\Http\Response;

/**
 * Point d'entrée unique du service d'assets, à enregistrer dans le conteneur DI.
 *
 * Remplace l'ancien `Core\Support\AssetManager` (classe statique à état mutable
 * couplée à `Core\File`, `Core\Logger`, `Core\Routing\*`). Ici :
 * - aucune méthode statique, aucun état partagé : on injecte une instance ;
 * - les dépendances (FileInterface/FileReaderInterface, Request) sont explicites,
 *   donc testable avec des doubles ;
 * - chaque responsabilité (URL, tags HTML, service HTTP) vit dans sa propre classe,
 *   ce qui permet de faire évoluer l'une sans toucher aux autres (ex: ajouter un
 *   AssetManifest pour un build tool ne touche pas AssetServer).
 *
 * Exemple d'enregistrement dans le conteneur :
 *
 *   $container->singleton(AssetManager::class, fn () => AssetManager::create(
 *       files: $container->get(FileInterface::class),
 *       reader: $container->get(FileReaderInterface::class),
 *       config: new AssetConfig(cacheMaxAge: 604800),
 *   ));
 *
 * Exemple d'utilisation dans un contrôleur :
 *
 *   public function styles(Request $request, AssetManager $assets): Response
 *   {
 *       return $assets->respond($request, 'css', 'app.css');
 *   }
 */
final class AssetManager
{
    public function __construct(
        private readonly AssetUrlGenerator $urls,
        private readonly AssetTagBuilder $tags,
        private readonly AssetServer $server,
    ) {}

    public static function create(
        FileInterface $files,
        FileReaderInterface $reader,
        ?AssetManifest $manifest = null,
        ?AssetConfig $config = null,
        string $routePrefix = '/assets',
    ): self {
        $config ??= AssetConfig::default();
        $urls = new AssetUrlGenerator($files, $manifest, $routePrefix);

        return new self(
            $urls,
            new AssetTagBuilder($urls, $files, $reader),
            new AssetServer($files, $reader, $config),
        );
    }
    public function urls(): AssetUrlGenerator
    {
        return $this->urls;
    }
    public function url(Request $request, string $type, string $filename, bool $versioned = true): string
    {
        return $this->urls->url($request, $type, $filename, $versioned);
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    public function css(Request $request, string $label, string $filename, array $attributes = []): string
    {
        return $this->tags->css($request, $label, $filename, $attributes);
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    public function js(Request $request, string $label, string $filename, array $attributes = []): string
    {
        return $this->tags->js($request, $label, $filename, $attributes);
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    public function preload(Request $request, string $label, string $filename, string $as, array $attributes = []): string
    {
        return $this->tags->preload($request, $label, $filename, $as, $attributes);
    }

    public function inline(string $label, string $filename): string
    {
        return $this->tags->inline($label, $filename);
    }

    /**
     * Sert l'asset brut en HTTP (à brancher sur une route type GET /assets/{type}/{filename}).
     *
     * @throws Exception\AssetNotFoundException
     * @throws Exception\AssetForbiddenException
     */
    public function respond(Request $request, string $type, string $filename): Response
    {
        return $this->server->respond($request, $type, $filename);
    }
}
