<?php

declare(strict_types=1);

namespace Core\Mail;

final class Envelope
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     */
    public function __construct(
        public readonly string $from,
        public readonly array $to,
        public readonly string $subject,
        public readonly array $cc = [],
        public readonly array $bcc = [],
        public readonly ?string $replyTo = null,
    ) {
    }
}
