<?php

declare(strict_types=1);

namespace Core\Support\Asset\Exception;

use Core\Exceptions\Http\HttpException;

/**
 * Base commune des erreurs du service d'assets.
 *
 * Contrairement à l'ancien AssetManager qui retournait directement des objets
 * Response (403, 404, 500...) depuis des méthodes privées profondément imbriquées
 * — ce qui obligeait chaque appelant à vérifier des retours `?Response` en cascade —
 * ces classes lèvent une vraie exception. Le HttpKernel existant sait déjà attraper
 * n'importe quel Throwable et le déléguer à un ExceptionHandlerInterface : il suffit
 * que l'ExceptionHandler de l'application fasse un `instanceof AssetException` pour
 * rendre la Response HTTP appropriée (404, 403, etc.), au même endroit que toutes
 * les autres erreurs de l'application.
 */
abstract class AssetException extends HttpException
{
    abstract public function statusCode(): int;
}