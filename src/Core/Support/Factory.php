<?php

declare(strict_types=1);

namespace Core\Support;

use Core\Http\Response;

class Factory
{
    /**
     * Instance unique de la factory
     */
    private static ?self $instance = null;

    /**
     * Container pour stocker les instances
     */
    private array $instances = [];

    /**
     * Container pour stocker les configurations
     */
    private array $configs = [];

    /**
     * Constructeur privé (pattern Singleton)
     */
    private function __construct() {}

    /**
     * Récupère l'instance unique de la factory
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Enregistre une configuration pour une classe
     */
    public static function config(string $class, array $config): self
    {
        $instance = self::getInstance();
        $instance->configs[$class] = $config;
        return $instance;
    }

    /**
     * Crée ou récupère une instance d'une classe
     */
    public static function make(string $class, array $params = []): object
    {
        $instance = self::getInstance();
        $key = $class . '_' . md5(serialize($params));

        // Vérifier si l'instance existe déjà
        if (isset($instance->instances[$key])) {
            return $instance->instances[$key];
        }

        // Créer une nouvelle instance
        $object = $instance->createInstance($class, $params);
        $instance->instances[$key] = $object;

        return $object;
    }

    /**
     * Crée une nouvelle instance (non partagée)
     */
    public static function create(string $class, array $params = []): object
    {
        $instance = self::getInstance();
        return $instance->createInstance($class, $params);
    }

    /**
     * Crée une instance avec gestion des configurations
     */
    private function createInstance(string $class, array $params = []): object
    {
        // Vérifier si la classe existe
        if (!class_exists($class)) {
            throw new \RuntimeException("La classe '{$class}' n'existe pas.");
        }

        // Appliquer la configuration si elle existe
        if (isset($this->configs[$class])) {
            $params = array_merge($this->configs[$class], $params);
        }

        // Créer l'objet
        return new $class(...$params);
    }

    /**
     * Appelle une méthode statique d'une classe
     */
    public static function call(string $class, string $method, array $params = []): mixed
    {
        if (!class_exists($class)) {
            throw new \RuntimeException("La classe '{$class}' n'existe pas.");
        }

        if (!method_exists($class, $method)) {
            throw new \RuntimeException("La méthode '{$method}' n'existe pas dans la classe '{$class}'.");
        }

        return $class::$method(...$params);
    }

    /**
     * Réinitialise la factory
     */
    public static function reset(): void
    {
        $instance = self::getInstance();
        $instance->instances = [];
        $instance->configs = [];
    }

    /**
     * Supprime une instance du cache
     */
    public static function forget(string $class, array $params = []): bool
    {
        $instance = self::getInstance();
        $key = $class . '_' . md5(serialize($params));

        if (isset($instance->instances[$key])) {
            unset($instance->instances[$key]);
            return true;
        }
        return false;
    }
    
    // ==================== MÉTHODES STATIQUES POUR LES REDIRECTIONS ====================

    /**
     * Crée une réponse de redirection
     */
    public static function redirect(string $url, int $statusCode = 302, array $headers = []): Response
    {
        return Response::redirect($url, $statusCode, $headers);
    }

    /**
     * Redirection temporaire (302)
     */
    public static function redirectTo(string $url, array $headers = []): Response
    {
        return self::redirect($url, 302, $headers);
    }

    /**
     * Redirection permanente (301)
     */
    public static function redirectPermanent(string $url, array $headers = []): Response
    {
        return self::redirect($url, 301, $headers);
    }

    /**
     * Redirection avec statut 303 (See Other)
     */
    public static function redirectSeeOther(string $url, array $headers = []): Response
    {
        return self::redirect($url, 303, $headers);
    }

    /**
     * Redirection temporaire avec conservation de la méthode (307)
     */
    public static function redirectTemporary(string $url, array $headers = []): Response
    {
        return self::redirect($url, 307, $headers);
    }

    /**
     * Redirection permanente avec conservation de la méthode (308)
     */
    public static function redirectPermanentKeepMethod(string $url, array $headers = []): Response
    {
        return self::redirect($url, 308, $headers);
    }

    /**
     * Redirection vers la page précédente (HTTP_REFERER)
     */
    public static function redirectBack(string $default = '/', array $headers = []): Response
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? $default;
        return self::redirect($referer, 302, $headers);
    }

    /**
     * Redirection avec message flash (via session)
     */
    public static function redirectWith(string $url, string $key, string|array $message, int $statusCode = 302): Response
    {
        // Démarrer la session si elle n'est pas active
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // Stocker le message flash
        $_SESSION['flash'][$key] = $message;

        return self::redirect($url, $statusCode);
    }

    /**
     * Redirection avec message de succès
     */
    public static function redirectWithSuccess(string $url, string $message, int $statusCode = 302): Response
    {
        return self::redirectWith($url, 'success', $message, $statusCode);
    }

    /**
     * Redirection avec message d'erreur
     */
    public static function redirectWithError(string $url, string $message, int $statusCode = 302): Response
    {
        return self::redirectWith($url, 'error', $message, $statusCode);
    }

    /**
     * Redirection vers une route nommée (si vous avez un routeur)
     */
    public static function redirectRoute(string $routeName, array $params = [], int $statusCode = 302): Response
    {
        // Exemple avec un routeur hypothétique
        // $url = Router::generate($routeName, $params);
        // return self::redirect($url, $statusCode);

        // Pour l'exemple, on construit une URL simple
        $url = '/' . ltrim($routeName, '/');
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        return self::redirect($url, $statusCode);
    }
    
    // ==================== MÉTHODES POUR LES RÉPONSES JSON ====================

    /**
     * Crée une réponse JSON
     */
    public static function json(mixed $data, int $statusCode = 200, array $headers = []): Response
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Erreur lors de l\'encodage JSON: ' . json_last_error_msg());
        }

        $headers = array_merge(['Content-Type' => 'application/json; charset=utf-8'], $headers);

        return self::make(Response::class, [$json, $statusCode, $headers]);
    }
    
    // ==================== MÉTHODES POUR LES RÉPONSES D'ERREUR ====================

    /**
     * Crée une réponse d'erreur 404
     */
    public static function notFound(string $message = 'Page not found', array $headers = []): Response
    {
        return self::make(Response::class, [$message, 404, $headers]);
    }

    /**
     * Crée une réponse d'erreur 403
     */
    public static function forbidden(string $message = 'Forbidden', array $headers = []): Response
    {
        return self::make(Response::class, [$message, 403, $headers]);
    }

    /**
     * Crée une réponse d'erreur 500
     */
    public static function serverError(string $message = 'Internal Server Error', array $headers = []): Response
    {
        return self::make(Response::class, [$message, 500, $headers]);
    }
    
    // ==================== MÉTHODES DE CONVENANCE ====================

    /**
     * Raccourci pour créer une réponse vide
     */
    public static function noContent(array $headers = []): Response
    {
        return self::make(Response::class, ['', 204, $headers]);
    }

    /**
     * Raccourci pour créer une réponse avec du contenu HTML
     */
    public static function html(string $content, int $statusCode = 200, array $headers = []): Response
    {
        $headers = array_merge(['Content-Type' => 'text/html; charset=utf-8'], $headers);
        return self::make(Response::class, [$content, $statusCode, $headers]);
    }

    /**
     * Raccourci pour créer une réponse avec du contenu texte brut
     */
    public static function text(string $content, int $statusCode = 200, array $headers = []): Response
    {
        $headers = array_merge(['Content-Type' => 'text/plain; charset=utf-8'], $headers);
        return self::make(Response::class, [$content, $statusCode, $headers]);
    }

    /**
     * Téléchargement de fichier
     */
    public static function download(string $filePath, ?string $fileName = null, array $headers = []): Response
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException("Le fichier '{$filePath}' n'existe pas ou n'est pas lisible.");
        }

        $fileName = $fileName ?? basename($filePath);
        $content = file_get_contents($filePath);
        $mimeType = mime_content_type($filePath) ?: 'application/octet-stream';

        $headers = array_merge([
            'Content-Type' => $mimeType,
            'Content-Disposition' => "attachment; filename=\"$fileName\"",
            'Content-Length' => (string)filesize($filePath),
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'public'
        ], $headers);

        return self::make(Response::class, [$content, 200, $headers]);
    }
}
