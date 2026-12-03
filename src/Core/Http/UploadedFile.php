<?php

declare(strict_types=1);

namespace Core\Http;

use RuntimeException;

final class UploadedFile
{
    public function __construct(
        private readonly string $originalName,
        private readonly string $clientMimeType,
        private readonly int $size,
        private readonly string $tmpPath,
        private readonly int $error,
    ) {
    }

    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK;
    }

    public function getError(): int
    {
        return $this->error;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    /**
     * Attention : fourni par le client, donc non fiable pour une décision de sécurité
     * (utiliser plutôt une détection du type MIME réel côté serveur avant tout traitement).
     */
    public function getClientMimeType(): string
    {
        return $this->clientMimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getTmpPath(): string
    {
        return $this->tmpPath;
    }

    /**
     * Déplace le fichier temporaire vers $directory/$name.
     *
     * Utilise move_uploaded_file() en contexte réel de requête HTTP (vérifie que le
     * fichier a bien été uploadé via POST, protection anti path/file-injection), et
     * retombe sur rename() en dehors de ce contexte (tests, CLI) où is_uploaded_file()
     * renvoie toujours false par nature.
     */
    public function move(string $directory, ?string $name = null): string
    {
        if (!$this->isValid()) {
            throw new RuntimeException(
                "Impossible de déplacer un upload invalide (code erreur PHP: {$this->error})."
            );
        }

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException("Impossible de créer le répertoire de destination [{$directory}].");
        }

        $target = rtrim($directory, '/') . '/' . ($name ?? $this->originalName);

        $moved = is_uploaded_file($this->tmpPath)
            ? move_uploaded_file($this->tmpPath, $target)
            : rename($this->tmpPath, $target);

        if (!$moved) {
            throw new RuntimeException("Échec du déplacement du fichier uploadé vers [{$target}].");
        }

        return $target;
    }
}