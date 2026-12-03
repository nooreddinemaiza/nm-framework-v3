<?php
declare(strict_types=1);

namespace Core\View\Component;

class Flash extends Component
{
    protected function getViewName(): string
    {
        return 'components.flash';
    }

    protected function getViewData(): array
    {
        $flash = $_SESSION['_flash'] ?? [];

        return array_merge([
            'messages' => $flash,
            'dismissible' => true,
            'autoDismiss' => 5000,
            'attributes' => [],
        ], $this->data);
    }

    /**
     * Ajoute un message flash
     */
    public static function add(string $type, string $message): void
    {
        if (!isset($_SESSION['_flash'])) {
            $_SESSION['_flash'] = [];
        }
        $_SESSION['_flash'][] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    /**
     * Récupère et efface les messages flash
     */
    public static function get(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $messages;
    }
    public static function clear()
    {
        unset($_SESSION['_flash']);
    }
}