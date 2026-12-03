<?php

declare(strict_types=1);

namespace App\Controllers\Concerns;

use App\Models\User;
use Core\Exceptions\Http\NotFoundHttpException;

/**
 * Remplace la méthode requireSuperAdmin() recopiée dans chaque contrôleur
 * du tableau de bord. À utiliser dans une classe qui possède une propriété
 * $session (SessionInterface).
 */
trait RequiresSuperAdmin
{
    private function requireSuperAdmin(): User
    {
        $userId = $this->session->getUserId();
        $user = $userId === null ? null : User::find($userId);
        if (!$user instanceof User || !$user->is_active() || !$user->isSuper()) {
            throw new NotFoundHttpException();
        }

        return $user;
    }
}