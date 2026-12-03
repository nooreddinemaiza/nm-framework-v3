<?php

declare(strict_types=1);

namespace App\Controllers\Concerns;

use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Throwable;

/**
 * Gestion commune des réponses JSON des pages de réglages
 * (même contrat que l'installation : { success, message?, errors? }).
 * À utiliser dans une classe qui étend App\Controllers\Controller.
 */
trait RespondsWithSettingsErrors
{
    /**
     * Corps JSON de la requête, avec le token CSRF (passé en query string
     * par settings-client.js) réinjecté pour validatePost().
     */
    private function jsonInput(Request $request): mixed
    {
        if (!$request->isJson()) {
            throw new FailedProcessingException("Le type utilisé est non autorisé pour cette requête!");
        }

        $data = $request->json();
        $data[self::TOKEN_NAME] = $request->query('csrf_token');

        return $data;
    }

    /**
     * @param array<string, mixed> $extra champs ajoutés à la réponse (ex. 'state')
     */
    private function settingsSuccess(string $message, array $extra = []): Response
    {
        return $this->jsonResponse(['success' => true, 'message' => $message] + $extra);
    }

    private function settingsFailure(Throwable $e): Response
    {
        if ($e instanceof InvalidCredentianlsException) {
            // Typiquement : limite de tentatives atteinte -> message général.
            $message = implode(' ', array_map('strval', array_values((array) $e->getErrors())));

            return $this->jsonResponse(['success' => false, 'errors' => ['general' => $message]]);
        }

        if ($e instanceof InputErrorException || method_exists($e, 'getErrors')) {
            $errors = $e->getErrors();
            if (!empty($errors)) {
                return $this->jsonResponse(['success' => false, 'errors' => $errors]);
            }
        }

        return $this->jsonResponse(['success' => false, 'errors' => ['general' => $e->getMessage()]]);
    }
}