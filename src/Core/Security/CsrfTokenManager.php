<?php

namespace Core\Security;

use Core\Http\SessionInterface;

/**
 * Classe de gestion des tokens CSRF
 * Utilise la classe Session pour la persistance
 */
class CsrfTokenManager
{
    private const TOKEN_LIFETIME = 3600; // 1 heure
    public const INPUT_NAME = 'csrf_token';
    public const HEADER_NAME = 'x-csrf-token';

    public function __construct(
        private readonly SessionInterface $session,
        private readonly string $token_name = 'csrf_token'
    ) {
    }
    /**
     * Retourne le token CSRF courant, en le créant si nécessaire.
     *
     * Les tokens CSRF sont réutilisables pendant leur durée de vie afin que
     * plusieurs onglets d'une même session restent valides simultanément.
     */
    public function generateToken(): string
    {
        $this->session->start();

        $tokenData = $this->session->get($this->token_name);
        if ($this->isValidTokenData($tokenData)) {
            return $tokenData['value'];
        }

        return $this->createToken();
    }

    private function createToken(): string
    {
        $tokenGenerator = new TokenGenerator;
        $token = $tokenGenerator->generate();

        $this->session->set($this->token_name, [
            'value' => $token,
            'created_at' => time()
        ]);

        return $token;
    }
    public function getName(): string
    {
        return $this->token_name;
    }
    /**
     * Récupère le token CSRF actuel ou en génère un nouveau
     */
    public function getToken(): string
    {
        return $this->generateToken();
    }

    private function isValidTokenData(mixed $tokenData): bool
    {
        return is_array($tokenData)
            && isset($tokenData['value'], $tokenData['created_at'])
            && is_string($tokenData['value'])
            && $tokenData['value'] !== ''
            && is_numeric($tokenData['created_at'])
            && !$this->isTokenExpired($tokenData);
    }

    /**
     * Vérifie si le token a expiré
     */
    private static function isTokenExpired(mixed $tokenData): bool
    {
        if (
            !is_array($tokenData)
            || !isset($tokenData['created_at'])
            || !is_numeric($tokenData['created_at'])
        ) {
            return true;
        }

        return (time() - (int) $tokenData['created_at']) > self::TOKEN_LIFETIME;
    }

    /**
     * Génère une balise meta pour le token CSRF
     */
    public function getMetaTag(string $name = 'csrf-token'): string
    {
        $token = $this->getToken();
        return sprintf(
            '<meta name="%s" content="%s">',
            htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($token, ENT_QUOTES, 'UTF-8')
        );
    }

    /**
     * Génère un champ input hidden pour le token CSRF
     */
    public function getInputField(): string
    {
        $token = $this->getToken();
        return sprintf(
            '<input type="hidden" name="%s" value="%s">',
            htmlspecialchars($this->token_name, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($token, ENT_QUOTES, 'UTF-8')
        );
    }

    /**
     * Retourne uniquement le token (string brut)
     */
    public function getTokenString(): string
    {
        return $this->getToken();
    }

    /**
     * Génère un token sous forme de tableau associatif
     */
    public function getTokenArray(string $key = 'csrf_token'): array
    {
        return [$key => $this->getToken()];
    }

    /**
     * Génère un token au format JSON
     */
    public function getTokenJson(string $key = 'csrf_token'): string
    {
        return json_encode($this->getTokenArray($key));
    }

    /**
     * Vérifie si le token CSRF est valide
     */
    public function validateToken($token): bool
    {
        if (!$token || !is_string($token)) {
            return false;
        }
        $this->session->start();

        $tokenData = $this->session->get($this->token_name);

        if ($tokenData === null) {
            return false;
        }

        if (!$this->isValidTokenData($tokenData)) {
            return false;
        }

        // Vérification avec protection contre les timing attacks
        return hash_equals($tokenData['value'], $token);
    }

    /**
     * Vérifie le token depuis la requête
     */
    public function validateRequest(string $fieldName = 'csrf_token'): bool
    {
        // Vérifier dans POST
        if (isset($_POST[$fieldName])) {
            return $this->validateToken($_POST[$fieldName]);
        }

        // Vérifier dans les headers HTTP
        $headers = [
            'HTTP_X_CSRF_TOKEN',
            'HTTP_X_XSRF_TOKEN',
            'HTTP_CSRF_TOKEN'
        ];

        foreach ($headers as $header) {
            if (isset($_SERVER[$header])) {
                return $this->validateToken($_SERVER[$header]);
            }
        }

        // Vérifier dans GET (déconseillé mais possible)
        if (isset($_GET[$fieldName])) {
            return $this->validateToken($_GET[$fieldName]);
        }

        return false;
    }

    /**
     * Régénère le token CSRF
     */
    public function regenerateToken(): string
    {
        $this->session->start();

        return $this->createToken();
    }

    /**
     * Supprime le token CSRF
     */
    public function deleteToken(): void
    {
        $this->session->start();
        $this->session->delete($this->token_name);
    }

    /**
     * Vérifie la requête et lève une exception si invalide
     */
    public function validateOrFail(string $fieldName = 'csrf_token', string $message = 'Invalid CSRF token'): void
    {
        if (!$this->validateRequest($fieldName)) {
            http_response_code(403);
            throw new \RuntimeException($message);
        }
    }

    /**
     * Middleware pour valider automatiquement le CSRF
     */
    public function middleware(string $fieldName = 'csrf_token'): bool
    {
        // Ne vérifier que pour les méthodes POST, PUT, PATCH, DELETE
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            return $this->validateRequest($fieldName);
        }

        return true; // GET et HEAD ne nécessitent pas de validation
    }

    /**
     * Récupère les informations du token
     */
    public function getTokenInfo(): ?array
    {
        $this->session->start();

        $tokenData = $this->session->get($this->token_name);

        if (!is_array($tokenData) || !isset($tokenData['value'], $tokenData['created_at'])) {
            return null;
        }

        $createdAt = (int) $tokenData['created_at'];
        return [
            'value' => $tokenData['value'],
            'created_at' => $createdAt,
            'expires_at' => $createdAt + self::TOKEN_LIFETIME,
            'is_expired' => $this->isTokenExpired($tokenData),
            'age' => time() - $createdAt,
            'remaining' => max(0, self::TOKEN_LIFETIME - (time() - $createdAt))
        ];
    }
}
