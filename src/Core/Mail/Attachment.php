<?php

declare(strict_types=1);

namespace Core\Mail;

final class Attachment
{
    public function __construct(
        public readonly string $path,
        private readonly ?string $name = null,
        private readonly ?string $mimeType = null,
    ) {
    }

    public function getName(): string
    {
        return $this->name ?? basename($this->path);
    }

    public function getMimeType(): string
    {
        return $this->mimeType ?? (mime_content_type($this->path) ?: 'application/octet-stream');
    }
}
