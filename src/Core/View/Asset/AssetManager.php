<?php

declare(strict_types=1);

namespace Core\View\Asset;

use Core\Http\Request;
use Core\Support\Asset\AssetManager as AssetService;
use Core\View\Escaper;

/**
 * Centralise les feuilles de style et scripts requis par la page.
 *
 * Un même composant peut être rendu plusieurs fois dans une page (ex : une
 * carte produit affichée 20 fois) et chacune de ses instances peut appeler
 * style()/script() pour déclarer sa dépendance CSS/JS ; le style/script n'est
 * néanmoins inclus qu'une seule fois dans le <head>/avant </body> grâce à la
 * déduplication par URL (ou par contenu pour l'inline). Le layout n'a plus
 * qu'à afficher le résultat une seule fois via @styles / @scripts.
 *
 * Cette classe ne connaît plus les URLs finales : elle délègue leur résolution
 * (cache-busting par mtime ou par manifest, host/scheme) au service
 * Core\Support\Asset\AssetManager. style()/script() prennent donc un type +
 * un nom logique de fichier (ex: 'css', 'app.css'), exactement comme
 * AssetManager::css()/js() côté service. inlineStyle()/inlineScript() peuvent
 * soit recevoir du contenu déjà en main, soit un (type, filename) à lire via
 * le service (voir inlineStyleFrom()/inlineScriptFrom()).
 */
final class AssetManager
{
    /** @var array<string, array{href: string, attributes: array<string, string>}> clé = href */
    private array $styles = [];

    /** @var array<string, string> clé = hash du contenu */
    private array $inlineStyles = [];

    /** @var array<string, array{src: string, attributes: array<string, string>}> clé = src */
    private array $scripts = [];

    /** @var array<string, string> clé = hash du contenu */
    private array $inlineScripts = [];

    /** URL de base préfixée à url()/resolve() (ex: '/assets', 'https://cdn.exemple.com'). */
    private string $baseUrl = '';

    /**
     * Répertoires nommés enregistrés via registerPath(), ex:
     * 'images' => '/assets/img', 'avatars' => 'https://cdn.exemple.com/avatars'.
     *
     * @var array<string, string>
     */
    private array $paths = [];

    public function __construct(
        private readonly AssetService $assets,
        private readonly Request $request,
    ) {
    }

    public function setBaseUrl(string $baseUrl): static
    {
        $this->baseUrl = rtrim($baseUrl, '/');

        return $this;
    }

    /**
     * Enregistre un préfixe nommé, réutilisable ensuite via resolve('nom', 'fichier.ext')
     * ou @img('nom', 'fichier.ext') dans les templates.
     */
    public function registerPath(string $label, string $prefix): static
    {
        $this->paths[$label] = rtrim($prefix, '/');

        return $this;
    }

    /**
     * Construit une URL publique à partir d'un chemin relatif, en préfixant
     * baseUrl(). Utilisé par @url('css/app.css').
     */
    public function url(string $path): string
    {
        return $this->baseUrl . '/' . ltrim($path, '/');
    }

    /**
     * Résout un nom de fichier au sein d'un groupe nommé enregistré via
     * registerPath(). Utilisé par @img('images', 'logo.png') ou plus
     * généralement @asset('avatars', 'jean.jpg').
     */
    public function resolve(string $label, string $name): string
    {
        if (!isset($this->paths[$label])) {
            throw new \Core\View\ViewException(
                "Aucun répertoire d'assets enregistré sous le label [{$label}]. " .
                "Utilisez \$factory->assets()->registerPath('{$label}', '/chemin') au démarrage de l'application."
            );
        }

        return $this->paths[$label] . '/' . ltrim($name, '/');
    }

    /**
     * @param array<string, string> $attributes attributs HTML supplémentaires (ex: ['media' => 'print'])
     */
    public function style(string $type, string $filename, array $attributes = [], bool $versioned = true): static
    {
        $href = $this->assets->url($this->request, $type, $filename, $versioned);
        $this->styles[$href] = ['href' => $href, 'attributes' => $attributes];

        return $this;
    }

    public function inlineStyle(string $css): static
    {
        $this->inlineStyles[md5($css)] = $css;

        return $this;
    }
    public function cdn(string $type, string $href, array $attributes = [])
    {
        switch ($type) {
            case 'styles':
                $this->styles[$href] = ['href' => $href, 'attributes' => $attributes];
                break;

            case 'scripts':
                $this->scripts[$href] = ['src' => $href, 'attributes' => $attributes];
                break;

            default:
                # code...
                break;
        }
        return $this;
    }
    /**
     * Lit le fichier via le service d'assets (normalisation d'encodage incluse)
     * et l'inline directement, sans passer par une URL.
     */
    public function inlineStyleFrom(string $type, string $filename): static
    {
        $this->inlineStyle($this->assets->inline($type, $filename));

        return $this;
    }

    /**
     * @param array<string, string> $attributes attributs HTML supplémentaires (ex: ['defer' => 'defer', 'type' => 'module'])
     */
    public function script(string $type, string $filename, array $attributes = [], bool $versioned = true): static
    {
        $src = $this->assets->url($this->request, $type, $filename, $versioned);

        $this->scripts[$src] = ['src' => $src, 'attributes' => $attributes];

        return $this;
    }

    public function inlineScript(string $js): static
    {
        $this->inlineScripts[md5($js)] = $js;

        return $this;
    }

    public function inlineScriptFrom(string $type, string $filename): static
    {
        $this->inlineScript($this->assets->inline($type, $filename));

        return $this;
    }

    public function renderStyles(): string
    {
        $html = [];

        foreach ($this->styles as $style) {
            if (isset($style['attributes']['skiped']) && $style['attributes']['skiped'])
                continue;
            $attributePairs = [sprintf('href="%s"', Escaper::escape($style['href']))];

            foreach ($style['attributes'] as $name => $value) {
                if ($name === 'skiped')
                    continue;
                $attributePairs[] = sprintf('%s="%s"', Escaper::escape($name), Escaper::escape($value));
            }

            $html[] = '<link rel="stylesheet" ' . implode(' ', $attributePairs) . '>';
        }

        foreach ($this->inlineStyles as $css) {
            $html[] = "<style>{$css}</style>";
        }

        return implode("\n", $html);
    }

    public function renderScripts(): string
    {
        $html = [];

        foreach ($this->scripts as $script) {
            if (isset($script['attributes']['skiped']) && $script['attributes']['skiped'])
                continue;
            $attributePairs = [sprintf('src="%s"', Escaper::escape($script['src']))];

            foreach ($script['attributes'] as $name => $value) {
                if ($name === 'skiped')
                    continue;
                $attributePairs[] = sprintf('%s="%s"', Escaper::escape($name), Escaper::escape($value));
            }

            $html[] = '<script ' . implode(' ', $attributePairs) . '></script>';
        }

        foreach ($this->inlineScripts as $js) {
            $html[] = "<script>{$js}</script>";
        }

        return implode("\n", $html);
    }
}
