<?php

declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;

/**
 * Erreur métier du service d'invitations. Hérite d'InvalidArgumentException
 * pour être attrapée par les catch existants de vos contrôleurs (HTTP 422),
 * tout en exposant un code machine ($reason) utilisable côté JS.
 */
final class InvitationException extends InvalidArgumentException
{
    public const INVALID = 'invalid';
    public const REVOKED = 'revoked';
    public const EXPIRED = 'expired';
    public const EXHAUSTED = 'exhausted';
    public const ALREADY_MEMBER = 'already_member';
    public const ALREADY_USED = 'already_used';
    public const NOT_ALLOWED = 'not_allowed';
    public const INACTIVE_ACCOUNT = 'inactive_account';
    public const GROUP_OPEN = 'group_open';
    public const DUPLICATE_REQUEST = 'duplicate_request';
    public const TOO_MANY_REQUESTS = 'too_many_requests';
    public const COOLDOWN = 'cooldown';
    public const LIMIT = 'limit';
    public const NOT_PENDING = 'not_pending';

    public function __construct(string $message, public readonly string $reason = self::INVALID)
    {
        parent::__construct($message);
    }
}