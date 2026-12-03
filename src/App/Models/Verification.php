<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

final class Verification extends Model
{
    protected static string $table = 'verifications';

    protected static array $hidden = ['token_hash', 'code_hash'];


    public function isExpired(): bool
    {
        $expiresAt = $this->getAttribute('expires_at');

        if ($expiresAt === null) {
            return true;
        }

        return strtotime((string) $expiresAt) < time();
    }

    public function isUsed(): bool
    {
        return $this->getAttribute('used_at') !== null;
    }

    public function markAsUsed(): bool
    {
        $this->setAttribute('used_at', date('Y-m-d H:i:s'));

        return $this->save();
    }

    /**
     * Retrouve l'unique demande de vérification active (non utilisée, non expirée)
     * pour un utilisateur donné. C'est la seule source de vérité pour savoir si
     * une demande est en cours — la session ne sert qu'à des fins d'affichage.
     */
    public static function findActiveOne(mixed $userId, string $type): ?static
    {
        $verification = static::where('user_id', '=', $userId)
            ->where('type', '=', $type)
            ->whereNull('used_at')
            ->orderBy(static::$primaryKey, 'DESC')
            ->first();

        if ($verification === null || !$verification instanceof self) {
            return null;
        }

        if ($verification->isExpired()) {
            return null;
        }

        return $verification;
    }
    public static function hasActiveOne(mixed $userId, string $type): bool
    {
        return static::findActiveOne(
            $userId,
            $type
        ) !== null;
    }
    public function is_active(): bool
    {
        if ($this === null || !$this instanceof self) {
            return false;
        }

        if ($this->isExpired() || $this->used_at !== null) {
            return false;
        }
        return true;
    }

    public static function getLastOne(mixed $userId, string $type): ?static
    {
        $verification = static::where('user_id', '=', $userId)
            ->where('type', '=', $type)
            ->orderBy(static::$primaryKey, 'DESC')
            ->first();

        if ($verification === null || !($verification instanceof self)) {
            return null;
        }
        return $verification;
    }

}