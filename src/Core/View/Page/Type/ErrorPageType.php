<?php

declare(strict_types=1);

namespace Core\View\Page\Type;

use Core\View\Page\AbstractPageType;
use Core\View\Page\Page;

/**
 * Touche « erreur » : applique le code HTTP de la page et un titre par défaut.
 */
final class ErrorPageType extends AbstractPageType
{
    private const MESSAGES = [
        400 => 'Requête invalide',
        401 => 'Authentification requise',
        403 => 'Accès interdit',
        404 => 'Page introuvable',
        405 => 'Méthode non autorisée',
        419 => 'Session expirée',
        429 => 'Trop de requêtes',
        500 => 'Erreur interne du serveur',
        503 => 'Service indisponible',
    ];

    public function name(): string
    {
        return 'error';
    }

    public function view(): string
    {
        return 'pages.error';
    }

    public function defaults(): array
    {
        return [
            'pageClass' => 'error',
            'code' => 500,
            'message' => null,
        ];
    }

    public function configure(Page $page): void
    {
        $data = $page->data();
        $code = isset($data['code']) ? (int) $data['code'] : 500;

        if ($code < 400 || $code > 599) {
            $code = 500;
        }

        $label = self::MESSAGES[$code] ?? 'Erreur';

        $page->status($code);
        $page->with('code', $code);

        if (!isset($data['message']) || $data['message'] === null || $data['message'] === '') {
            $page->with('message', $label);
        }

        if ($page->title() === null) {
            $page->title("{$code} — {$label}");
        }

        $page->style('css', '/error.css');
    }
}
