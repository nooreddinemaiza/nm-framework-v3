<?php

declare(strict_types=1);

namespace Core\Debug;

use Throwable;

final class ErrorPageRenderer
{
    public function render(Throwable $exception): string
    {
        $title   = $this->escape($exception::class);
        $message = $this->escape($exception->getMessage());
        $file    = $this->escape($exception->getFile());
        $line    = $exception->getLine();
        $trace   = $this->escape($exception->getTraceAsString());
        $snippet = $this->renderSourceSnippet($exception->getFile(), $line);
        $chain   = $this->renderCauseChain($exception->getPrevious());

        return <<<HTML
        <!DOCTYPE html>
        <html lang="fr">
        <head>
        <meta charset="UTF-8">
        <title>{$title}</title>
        <style>
        body { font-family: -apple-system, BlinkMacSystemFont, sans-serif; margin: 0; background: #1e1e1e; color: #ddd; }
        .header { background: #b91c1c; color: #fff; padding: 1.5rem 2rem; }
        .header h1 { margin: 0; font-size: 1rem; font-weight: 600; opacity: .85; }
        .header p { margin: .5rem 0 0; font-size: 1.3rem; }
        .location { padding: .75rem 2rem; background: #2d2d2d; font-family: monospace; font-size: .85rem; color: #aaa; }
        .snippet, .trace, .cause { margin: 1rem 2rem; background: #2d2d2d; border-radius: 6px; padding: 1rem; overflow: auto; }
        .snippet pre, .trace pre, .cause pre { margin: 0; font-family: monospace; font-size: .85rem; line-height: 1.6; white-space: pre-wrap; }
        .snippet .highlight { background: #7f1d1d; display: block; }
        .snippet .line-number { color: #888; display: inline-block; width: 3em; text-align: right; margin-right: 1em; user-select: none; }
        h2 { margin: 0 0 .5rem; font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; color: #999; }
        </style>
        </head>
        <body>
        <div class="header"><h1>{$title}</h1><p>{$message}</p></div>
        <div class="location">{$file}:{$line}</div>
        <div class="snippet"><h2>Contexte</h2><pre>{$snippet}</pre></div>
        <div class="trace"><h2>Stack trace</h2><pre>{$trace}</pre></div>
        {$chain}
        </body>
        </html>
        HTML;
    }

    private function renderCauseChain(?Throwable $cause, int $depth = 0): string
    {
        if ($cause === null || $depth >= 5) {
            return '';
        }

        $class   = $this->escape($cause::class);
        $message = $this->escape($cause->getMessage());
        $trace   = $this->escape($cause->getTraceAsString());

        return <<<HTML
        <div class="cause">
        <h2>Causé par : {$class}</h2>
        <pre>{$message}

        {$trace}</pre>
        </div>
        HTML . $this->renderCauseChain($cause->getPrevious(), $depth + 1);
    }

    private function renderSourceSnippet(string $file, int $line, int $context = 5): string
    {
        if (!is_file($file)) {
            return '(fichier source indisponible)';
        }

        $lines = file($file);

        if ($lines === false) {
            return '(impossible de lire le fichier source)';
        }

        $start = max(0, $line - 1 - $context);
        $end   = min(count($lines) - 1, $line - 1 + $context);

        $output = [];

        for ($i = $start; $i <= $end; $i++) {
            $number    = $i + 1;
            $code      = $this->escape(rtrim($lines[$i]));
            $prefixed  = sprintf('<span class="line-number">%d</span>%s', $number, $code);
            $output[]  = $number === $line ? "<span class=\"highlight\">{$prefixed}</span>" : $prefixed;
        }

        return implode("\n", $output);
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}