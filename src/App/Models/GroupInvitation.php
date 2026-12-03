<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Model;

/**
 * Lien d'invitation à un groupe.
 *
 * Le jeton en clair n'est jamais stocké : seule son empreinte sha256 l'est.
 * Le statut persisté peut être en retard (« active » alors que la date est passée) ;
 * effectiveStatus() est la source de vérité, refreshStatus() resynchronise la base.
 *
 * @property int         $id
 * @property int         $group_id
 * @property int|null    $created_by
 * @property string      $token_hash
 * @property string|null $label
 * @property string      $status
 * @property int|null    $max_uses
 * @property int         $uses_count
 * @property string|null $registration_role
 * @property string      $expires_at
 */
final class GroupInvitation extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_EXHAUSTED = 'exhausted';

    protected static string $table = 'group_invitations';

    /** @var list<string>|null */
    private ?array $emailsCache = null;

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?static
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 128) {
            return null;
        }

        /** @var static|null $invitation */
        $invitation = static::where('token_hash', '=', self::hashToken($token))->latest()->first();

        return $invitation;
    }

    /**
     * @return list<static>
     */
    public static function forGroup(int $groupId): array
    {
        /** @var list<static> $rows */
        $rows = static::table()
            ->where('group_id', '=', $groupId)
            ->orderBy('created_at', 'DESC')
            ->get();

        return $rows;
    }

    public static function countActiveForGroup(int $groupId): int
    {
        return static::table()
            ->where('group_id', '=', $groupId)
            ->where('status', '=', self::STATUS_ACTIVE)
            ->where('expires_at', '>', date('Y-m-d H:i:s'))
            ->count();
    }

    public static function activeRegistrationGroupId(): ?int
    {
        /** @var static|null $invitation */
        $invitation = static::table()
            ->where('status', '=', self::STATUS_ACTIVE)
            ->where('expires_at', '>', date('Y-m-d H:i:s'))
            ->whereNotNull('registration_role')
            ->orderBy('created_at', 'ASC')
            ->first();

        return $invitation === null
            ? null
            : (int) $invitation->getAttribute('group_id');
    }

    public function isExpired(): bool
    {
        return strtotime((string) $this->getAttribute('expires_at')) <= time();
    }

    public function maxUses(): ?int
    {
        $max = $this->getAttribute('max_uses');

        return $max === null ? null : (int) $max;
    }

    public function registrationRole(): ?string
    {
        $role = $this->getAttribute('registration_role');

        return $role === null || $role === '' ? null : (string) $role;
    }

    public function createsAccounts(): bool
    {
        return $this->registrationRole() !== null;
    }

    public function usesCount(): int
    {
        return (int) $this->getAttribute('uses_count', 0);
    }

    public function remainingUses(): ?int
    {
        $max = $this->maxUses();

        return $max === null ? null : max(0, $max - $this->usesCount());
    }

    public function isExhausted(): bool
    {
        $remaining = $this->remainingUses();

        return $remaining !== null && $remaining <= 0;
    }

    public function effectiveStatus(): string
    {
        $status = (string) $this->getAttribute('status', self::STATUS_ACTIVE);
        if ($status !== self::STATUS_ACTIVE) {
            return $status;
        }
        if ($this->isExpired()) {
            return self::STATUS_EXPIRED;
        }

        return $this->isExhausted() ? self::STATUS_EXHAUSTED : self::STATUS_ACTIVE;
    }

    public function isUsable(): bool
    {
        return $this->effectiveStatus() === self::STATUS_ACTIVE;
    }

    /**
     * Persiste le statut calculé si la base est en retard.
     */
    public function refreshStatus(): void
    {
        $effective = $this->effectiveStatus();
        if ($effective !== (string) $this->getAttribute('status')) {
            $this->update(['status' => $effective, 'updated_at' => date('Y-m-d H:i:s')]);
        }
    }

    /**
     * @return list<string>
     */
    public function allowedEmails(): array
    {
        return $this->emailsCache ??= GroupInvitationEmail::emailsFor((int) $this->getKey());
    }

    public function isRestricted(): bool
    {
        return $this->allowedEmails() !== [];
    }

    public function allowsEmail(string $email): bool
    {
        return in_array(mb_strtolower(trim($email)), $this->allowedEmails(), true);
    }

    public function group(): ?Group
    {
        return Group::find((int) $this->getAttribute('group_id'));
    }
}