<?php

declare(strict_types=1);

namespace Core\Support\Asset;

use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Http\Request;

/**
 * Génère le HTML des balises <link>/<script>, y compris preload/prefetch et
 * l'inlining de contenu. Séparé de l'AssetManager pour rester testable et
 * réutilisable indépendamment de la logique de service HTTP (AssetServer).
 */
final class AssetTagBuilder
{
    public function __construct(
        private readonly AssetUrlGenerator $urls,
        private readonly FileInterface $files,
        private readonly FileReaderInterface $reader,
    ) {
    }

    /**
     * @param array<string, string|bool> $attributes attributs HTML additionnels,
     *        prioritaires sur les valeurs par défaut (ex: ['defer' => true, 'media' => 'print'])
     */
    public function css(Request $request, string $label, string $filename, array $attributes = []): string
    {
        $url = $this->urls->url($request, $label, $filename);

        $attrs = $this->buildAttributes([
            'rel'         => 'stylesheet',
            'href'        => $url,
            'crossorigin' => 'anonymous',
            ...$attributes,
        ]);

        return "<link{$attrs}>";
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    public function js(Request $request, string $label, string $filename, array $attributes = []): string
    {
        $url = $this->urls->url($request, $label, $filename);

        $attrs = $this->buildAttributes([
            'src'         => $url,
            'crossorigin' => 'anonymous',
            ...$attributes,
        ]);

        return "<script{$attrs}></script>";
    }

    /**
     * <link rel="preload"|"modulepreload"|"prefetch"> pour accélérer le chargement
     * critique (ex: police, hero image, bundle JS principal).
     *
     * @param array<string, string|bool> $attributes
     */
    public function preload(Request $request, string $label, string $filename, string $as, array $attributes = []): string
    {
        $url = $this->urls->url($request, $label, $filename);

        $attrs = $this->buildAttributes([
            'rel'  => 'preload',
            'href' => $url,
            'as'   => $as,
            ...$attributes,
        ]);

        return "<link{$attrs}>";
    }

    /**
     * Injecte le contenu du fichier directement dans la page (<style>/<script>
     * inline), utile pour du CSS/JS critique au-dessus de la ligne de flottaison.
     */
    public function inline(string $label, string $filename): string
    {
        if (!$this->files->exists($label, $filename)) {
            return '';
        }

        $extension = strtolower($this->files->getExtension($label, $filename));
        $content   = $this->normalizeEncoding($this->reader->read($label, $filename), $extension);

        return match ($extension) {
            'css'   => '<style>' . preg_replace('/^\s*@charset\s+["\'][^"\']*["\'];\s*/i', '', $content) . '</style>',
            'js'    => "<script>{$content}</script>",
            default => $content,
        };
    }

    /**
     * @param array<string, string|bool> $attributes
     */
    private function buildAttributes(array $attributes): string
    {
        $html = '';

        foreach ($attributes as $key => $value) {
            if (is_bool($value)) {
                if ($value) {
                    $html .= " {$key}";
                }
                continue;
            }

            $html .= " {$key}=\"" . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
        }

        return $html;
    }

    private function normalizeEncoding(string $content, string $extension): string
    {
        if (mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        $encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'ISO-8859-15', 'Windows-1252'], true);

        return $encoding !== false
            ? mb_convert_encoding($content, 'UTF-8', $encoding)
            : (string) @iconv('ISO-8859-1', 'UTF-8//IGNORE', $content);
    }
}