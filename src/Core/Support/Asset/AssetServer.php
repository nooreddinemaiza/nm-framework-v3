<?php

declare(strict_types=1);

namespace Core\Support\Asset;

use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\UploadedFile;
use Core\Support\Asset\Exception\AssetForbiddenException;
use Core\Support\Asset\Exception\AssetNotFoundException;

/**
 * Sert un asset statique en HTTP : validation, cache conditionnel (ETag /
 * If-Modified-Since), compression gzip, range requests, upload et download
 * forcé (Content-Disposition: attachment).
 *
 * Toute la logique qui lisait directement les superglobales dans l'ancien
 * AssetManager ($_SERVER['HTTP_IF_NONE_MATCH'], $_SERVER['HTTP_RANGE'], ...)
 * passe maintenant par le Request injecté, et chaque erreur (403/404/416) est
 * soit une exception de domaine (voir Exception/), soit une vraie Response
 * générée en un seul endroit — plus de chaînes de `if ($x !== null) return $x;`.
 */
final class AssetServer
{
    private const DEFAULT_MAX_UPLOAD_BYTES = 10 * 1024 * 1024; // 10 Mo

    public function __construct(
        private readonly FileInterface $files,
        private readonly FileReaderInterface $reader,
        private readonly AssetConfig $config = new AssetConfig(),
        private readonly int $maxUploadBytes = self::DEFAULT_MAX_UPLOAD_BYTES,
        /**
         * En prod, on vérifie is_uploaded_file() pour être sûr que le tmp_name
         * vient bien d'un upload HTTP réel (protection contre un tmp_name forgé).
         * Mettre à false uniquement dans les tests qui simulent des uploads.
         */
        private readonly bool $strictUploadValidation = true,
        /**
         * Types MIME acceptés pour storeImage()/uploadImage(), détectés depuis
         * le CONTENU réel du fichier (getimagesize), jamais depuis le nom ou
         * le Content-Type envoyé par le client. SVG volontairement absent :
         * c'est du XML potentiellement exécutable (XSS), à traiter à part.
         *
         * @var list<string>
         */
        private readonly array $allowedImageMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
        private readonly int $maxImageWidth = 8000,
        private readonly int $maxImageHeight = 8000,
    ) {
    }

    // -------------------------------------------------------------------------
    // Lecture / diffusion (inchangé, juste factorisé dans serve())
    // -------------------------------------------------------------------------

    /**
     * @throws AssetNotFoundException
     * @throws AssetForbiddenException
     */
    public function respond(Request $request, string $type, string $filename): Response
    {
        return $this->serve($request, $type, $filename, null);
    }

    /**
     * Comme respond(), mais force le téléchargement (Content-Disposition:
     * attachment) au lieu d'un affichage inline. $downloadName permet de
     * proposer un nom de fichier différent du nom de stockage.
     *
     * @throws AssetNotFoundException
     * @throws AssetForbiddenException
     */
    public function download(Request $request, string $type, string $filename, ?string $downloadName = null): Response
    {
        return $this->serve($request, $type, $filename, $downloadName ?? $filename);
    }

    private function serve(Request $request, string $type, string $filename, ?string $downloadName): Response
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $this->guard($type, $filename, $extension);

        $absolutePath = $this->files->getPath($type, $filename);
        $mtime = @filemtime($absolutePath) ?: time();
        $etag = $this->etag($absolutePath, $mtime);

        if (($cached = $this->notModifiedResponse($request, $mtime, $etag)) !== null) {
            $this->applyDisposition($cached, $downloadName);
            return $cached;
        }

        $content = $this->normalizeEncoding($this->reader->read($type, $filename), $extension);
        [$content, $encoding] = $this->compress($request, $content, $extension);

        $response = new Response($content, 200, [
            'Content-Type' => $this->config->mimeTypeFor($extension) ?? $this->files->getMimeType($type, $filename),
            'Content-Length' => (string) strlen($content),
            'Accept-Ranges' => 'bytes',
        ]);

        $this->applyCacheHeaders($response, $mtime, $etag);
        $this->applySecurityHeaders($response, $extension);
        $this->applyDisposition($response, $downloadName);

        if ($encoding !== null) {
            $response->withHeader('Content-Encoding', $encoding)->withHeader('Vary', 'Accept-Encoding');
        }

        if ($this->config->enableRangeRequests && $request->header('Range') !== null) {
            return $this->applyRange($request, $response, $content);
        }

        return $response;
    }

    // -------------------------------------------------------------------------
    // Upload
    // -------------------------------------------------------------------------

    /**
     * Valide et stocke un fichier uploadé, puis renvoie une Response JSON 201
     * avec les infos du fichier stocké. Pratique pour un endpoint d'upload
     * "clé en main" (POST /assets/{type}).
     *
     * Si tu préfères construire toi-même la réponse (redirection, vue, etc.),
     * utilise store() directement.
     *
     * @throws AssetForbiddenException
     */
    public function upload(UploadedFile $file, string $type, ?string $filename = null): Response
    {
        $info = $this->store($file, $type, $filename);

        return new Response(
            json_encode($info, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            201,
            ['Content-Type' => 'application/json']
        );
    }

    /**
     * Valide et écrit un fichier uploadé sur le disque via FileInterface,
     * puis renvoie ses infos (getInfo() enrichi du nom d'origine).
     *
     * @return array<string, mixed>
     * @throws AssetForbiddenException
     */
    public function store(UploadedFile $file, string $type, ?string $filename = null): array
    {
        $this->guardUpload($file);

        $sourceExtension = strtolower(pathinfo($file->getOriginalName(), PATHINFO_EXTENSION));
        $target = $filename ?? $this->generateUploadName($file->getOriginalName(), $sourceExtension);
        $targetExtension = strtolower(pathinfo($target, PATHINFO_EXTENSION));

        if (!$this->config->isAllowedExtension($targetExtension)) {
            throw AssetForbiddenException::disallowedExtension($targetExtension);
        }

        if (str_contains($target, '..') || str_contains($target, '\\') || str_contains($target, "\0")) {
            throw AssetForbiddenException::pathTraversal($target);
        }

        $handle = @fopen($file->getTmpPath(), 'rb');
        if ($handle === false) {
            throw AssetForbiddenException::invalidUpload("Impossible de lire le fichier temporaire uploadé.");
        }

        try {
            $this->files->writeStream($type, $target, $handle);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        // Ne pas se fier au simple "aucune exception" : on vérifie que le
        // fichier écrit fait bien la taille attendue (écriture partielle
        // possible sur certains filesystems sans que write() le détecte).
        $this->assertWritten($type, $target, $file->getSize());

        $info = $this->files->getInfo($type, $target);
        $info['original_name'] = $file->getOriginalName();
        $info['stored_name'] = $target;

        return $info;
    }

    /**
     * Vérifie que le fichier existe réellement sur le disque et que sa
     * taille correspond à ce qui était attendu. Supprime le fichier et lève
     * une exception si ce n'est pas le cas — c'est la seule vraie preuve de
     * succès, plutôt que de se fier à l'absence d'exception côté écriture.
     */
    private function assertWritten(string $type, string $target, int $expectedSize): void
    {
        if (!$this->files->exists($type, $target)) {
            throw AssetForbiddenException::invalidUpload(
                "Le fichier {$target} est introuvable après écriture."
            );
        }

        $actualSize = $this->files->getSize($type, $target);

        if ($actualSize !== $expectedSize) {
            $this->files->delete($type, $target);
            throw AssetForbiddenException::invalidUpload(
                "Écriture incomplète pour {$target} : {$actualSize} octets écrits sur {$expectedSize} attendus."
            );
        }
    }

    // -------------------------------------------------------------------------
    // Upload — validation spécifique aux images
    // -------------------------------------------------------------------------

    private const IMAGE_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    /**
     * Comme upload(), mais spécifique aux images : validation du contenu réel
     * (pas juste l'extension) + ré-encodage pour éliminer tout payload caché.
     *
     * @throws AssetForbiddenException
     */
    public function uploadImage(UploadedFile $file, string $type, ?string $filename = null): Response
    {
        $info = $this->storeImage($file, $type, $filename);

        return new Response(
            json_encode($info, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            201,
            ['Content-Type' => 'application/json']
        );
    }

    /**
     * Valide qu'il s'agit bien d'une image (contenu, pas extension), vérifie
     * les dimensions, puis la RÉ-ENCODE avant de l'écrire sur le disque.
     * Le fichier stocké n'est jamais l'upload brut du client : ça élimine les
     * métadonnées (EXIF/GPS) et tout payload dissimulé (polyglots).
     *
     * @return array<string, mixed>
     * @throws AssetForbiddenException
     */
    public function storeImage(UploadedFile $file, string $type, ?string $filename = null): array
    {
        $this->guardUpload($file);
        [$width, $height, $mime] = $this->guardImage($file);

        $extension = self::IMAGE_MIME_EXTENSIONS[$mime];
        $target = $filename ?? $this->generateUploadName($file->getOriginalName(), $extension);

        // Si un nom explicite est fourni, son extension doit rester cohérente
        // avec le contenu réel détecté (pas de .png qui contient un .gif).
        $targetExtension = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        if ($targetExtension !== '' && $targetExtension !== $extension) {
            throw AssetForbiddenException::invalidUpload(
                "L'extension du fichier ({$targetExtension}) ne correspond pas au contenu détecté ({$extension})."
            );
        }
        if ($targetExtension === '') {
            $target .= '.' . $extension;
        }

        if (str_contains($target, '..') || str_contains($target, '\\') || str_contains($target, "\0")) {
            throw AssetForbiddenException::pathTraversal($target);
        }

        $content = $this->reencodeImage($file->getTmpPath(), $mime);
        $this->files->write($type, $target, $content);
        $this->assertWritten($type, $target, strlen($content));

        $info = $this->files->getInfo($type, $target);
        $info['original_name'] = $file->getOriginalName();
        $info['stored_name'] = $target;
        $info['width'] = $width;
        $info['height'] = $height;

        return $info;
    }

    /**
     * @return array{0: int, 1: int, 2: string} [largeur, hauteur, mime réel]
     */
    private function guardImage(UploadedFile $file): array
    {
        $probe = @getimagesize($file->getTmpPath());

        if ($probe === false) {
            throw AssetForbiddenException::invalidUpload("Le fichier n'est pas une image valide.");
        }

        [$width, $height] = $probe;
        $mime = $probe['mime'] ?? '';

        if (!in_array($mime, $this->allowedImageMimeTypes, true)) {
            throw AssetForbiddenException::disallowedExtension($mime);
        }

        if ($width <= 0 || $height <= 0) {
            throw AssetForbiddenException::invalidUpload('Dimensions de l\'image invalides.');
        }

        if ($width > $this->maxImageWidth || $height > $this->maxImageHeight) {
            throw AssetForbiddenException::invalidUpload(
                "Image trop grande ({$width}x{$height}), maximum {$this->maxImageWidth}x{$this->maxImageHeight}."
            );
        }

        return [$width, $height, $mime];
    }

    /**
     * Redécode puis ré-encode l'image depuis zéro : élimine EXIF/GPS et tout
     * payload dissimulé dans les métadonnées ou après la fin du flux d'image
     * (polyglots). Nécessite l'extension GD.
     */
    private function reencodeImage(string $tmpPath, string $mime): string
    {
        if (!extension_loaded('gd')) {
            throw new \RuntimeException("L'extension GD est requise pour valider les images.");
        }

        $resource = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png' => @imagecreatefrompng($tmpPath),
            'image/gif' => @imagecreatefromgif($tmpPath),
            'image/webp' => @imagecreatefromwebp($tmpPath),
            default => false,
        };

        if (!$resource instanceof \GdImage) {
            throw AssetForbiddenException::invalidUpload(
                "Impossible de décoder l'image (fichier corrompu ou non supporté)."
            );
        }

        try {
            ob_start();
            $ok = match ($mime) {
                'image/jpeg' => imagejpeg($resource, null, 90),
                'image/png' => imagepng($resource),
                'image/gif' => imagegif($resource),
                'image/webp' => imagewebp($resource, null, 90),
                default => false,
            };
            $content = ob_get_clean();
        } finally {
            unset($resource);
        }

        if (!$ok || $content === false || $content === '') {
            throw AssetForbiddenException::invalidUpload("Échec du ré-encodage de l'image.");
        }

        return $content;
    }

    private function guardUpload(UploadedFile $file): void
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw AssetForbiddenException::invalidUpload($this->uploadErrorMessage($file->getError()));
        }

        if ($file->getSize() <= 0) {
            throw AssetForbiddenException::invalidUpload('Le fichier uploadé est vide.');
        }

        if ($file->getSize() > $this->maxUploadBytes) {
            throw AssetForbiddenException::fileTooLarge($file->getSize(), $this->maxUploadBytes);
        }

        if (
            $this->strictUploadValidation
            && ($file->getTmpPath() === '' || !is_uploaded_file($file->getTmpPath()))
        ) {
            throw AssetForbiddenException::invalidUpload(
                "Le fichier n'a pas été reçu via un upload HTTP valide."
            );
        }
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Le fichier dépasse la taille maximale autorisée.',
            UPLOAD_ERR_PARTIAL => "Le fichier n'a été que partiellement uploadé.",
            UPLOAD_ERR_NO_FILE => 'Aucun fichier n\'a été uploadé.',
            UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant côté serveur.',
            UPLOAD_ERR_CANT_WRITE => "Échec de l'écriture du fichier sur le disque.",
            UPLOAD_ERR_EXTENSION => "Une extension PHP a interrompu l'upload.",
            default => 'Upload invalide (code ' . $error . ').',
        };
    }

    private function generateUploadName(string $originalName, string $extension): string
    {
        $base = pathinfo($originalName, PATHINFO_FILENAME);
        $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', $base) ?? '';
        $base = trim($base, '-');
        $base = $base !== '' ? $base : 'fichier';

        $unique = bin2hex(random_bytes(8));

        return $extension !== '' ? "{$base}-{$unique}.{$extension}" : "{$base}-{$unique}";
    }

    // -------------------------------------------------------------------------
    // Content-Disposition
    // -------------------------------------------------------------------------

    private function applyDisposition(Response $response, ?string $downloadName): void
    {
        if ($downloadName === null) {
            return;
        }

        $response->withHeader('Content-Disposition', $this->contentDispositionHeader($downloadName));
    }

    /**
     * RFC 6266 : filename= (ASCII, fallback) + filename*= (UTF-8, nom réel).
     * On retire tout ce qui pourrait casser l'en-tête (quotes, CR/LF) et on
     * repart du basename pour éviter d'injecter des chemins.
     */
    private function contentDispositionHeader(string $downloadName): string
    {
        $safeName = basename($downloadName);
        $safeName = str_replace(['"', "\r", "\n"], '', $safeName);

        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $safeName) ?? 'download';

        return sprintf(
            'attachment; filename="%s"; filename*=UTF-8\'\'%s',
            $ascii,
            rawurlencode($safeName)
        );
    }

    // -------------------------------------------------------------------------
    // Inchangé
    // -------------------------------------------------------------------------

    private function guard(string $type, string $filename, string $extension): void
    {
        if (!$this->config->isAllowedExtension($extension)) {
            throw AssetForbiddenException::disallowedExtension($extension);
        }

        if (str_contains($filename, '..') || str_contains($filename, '\\') || str_contains($filename, "\0")) {
            throw AssetForbiddenException::pathTraversal($filename);
        }

        if (!$this->files->exists($type, $filename)) {
            throw new AssetNotFoundException;
        }
    }

    private function notModifiedResponse(Request $request, int $mtime, string $etag): ?Response
    {
        $ifNoneMatch = $request->header('If-None-Match');
        if ($ifNoneMatch !== null && trim($ifNoneMatch, '"') === $etag) {
            return $this->notModified($mtime, $etag);
        }

        $ifModifiedSince = $request->header('If-Modified-Since');
        if ($ifModifiedSince !== null) {
            $clientTime = strtotime($ifModifiedSince);
            if ($clientTime !== false && $clientTime >= $mtime) {
                return $this->notModified($mtime, $etag);
            }
        }

        return null;
    }

    private function notModified(int $mtime, string $etag): Response
    {
        $response = new Response('', 304);
        $this->applyCacheHeaders($response, $mtime, $etag);

        return $response;
    }

    /**
     * @return array{0: string, 1: ?string} [contenu final, encodage appliqué ou null]
     */
    private function compress(Request $request, string $content, string $extension): array
    {
        if (
            !$this->config->enableCompression
            || !$this->config->isCompressibleExtension($extension)
            || strlen($content) < $this->config->compressionThreshold
        ) {
            return [$content, null];
        }

        $acceptEncoding = $request->header('Accept-Encoding', '') ?? '';
        if (!str_contains($acceptEncoding, 'gzip')) {
            return [$content, null];
        }

        $compressed = gzencode($content, $this->config->compressionLevel);

        return $compressed !== false ? [$compressed, 'gzip'] : [$content, null];
    }

    private function applyRange(Request $request, Response $response, string $content): Response
    {
        $range = $request->header('Range', '') ?? '';

        if (!preg_match('/bytes=(\d+)-(\d*)/', $range, $matches)) {
            return $response; // Range mal formée : on ignore et sert le contenu complet.
        }

        $size = strlen($content);
        $start = (int) $matches[1];
        $end = $matches[2] !== '' ? (int) $matches[2] : $size - 1;

        if ($start > $end || $start >= $size) {
            return new Response('', 416, ['Content-Range' => "bytes */{$size}"]);
        }

        $length = $end - $start + 1;
        $slice = new Response(substr($content, $start, $length), 206, [
            'Content-Type' => $response->headers()->get('Content-Type') ?? 'application/octet-stream',
            'Content-Range' => "bytes {$start}-{$end}/{$size}",
            'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes',
        ]);

        foreach ($response->headers()->all() as $name => $values) {
            if (in_array($name, ['Content-Type', 'Content-Range', 'Content-Length'], true)) {
                continue;
            }
            $slice->withHeader($name, $values);
        }

        return $slice;
    }

    private function applyCacheHeaders(Response $response, int $mtime, string $etag): void
    {
        $maxAge = $this->config->cacheMaxAge;

        $response
            ->withHeader('Cache-Control', "public, max-age={$maxAge}, immutable")
            ->withHeader('Expires', gmdate('D, d M Y H:i:s', time() + $maxAge) . ' GMT')
            ->withHeader('Last-Modified', gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

        if ($this->config->enableEtag) {
            $response->withHeader('ETag', '"' . $etag . '"');
        }
    }

    private function applySecurityHeaders(Response $response, string $extension): void
    {
        $response->withHeader('X-Content-Type-Options', 'nosniff');

        match ($extension) {
            'svg' => $response->withHeader(
                'Content-Security-Policy',
                "default-src 'none'; style-src 'unsafe-inline'"
            ),
            'woff', 'woff2', 'ttf', 'otf', 'eot' => $response
                ->withHeader('Access-Control-Allow-Origin', '*')
                ->withHeader('Access-Control-Allow-Methods', 'GET'),
            default => null,
        };
    }

    private function etag(string $absolutePath, int $mtime): string
    {
        return md5($absolutePath . '-' . $mtime . '-' . (@filesize($absolutePath) ?: 0));
    }

    private function normalizeEncoding(string $content, string $extension): string
    {
        if (!$this->config->isTextExtension($extension)) {
            return $content;
        }

        if (!mb_check_encoding($content, 'UTF-8')) {
            $encoding = mb_detect_encoding($content, ['UTF-8', 'ISO-8859-1', 'ISO-8859-15', 'Windows-1252'], true);
            $content = $encoding !== false
                ? mb_convert_encoding($content, 'UTF-8', $encoding)
                : (string) @iconv('ISO-8859-1', 'UTF-8//IGNORE', $content);
        }

        if ($extension === 'css') {
            $content = preg_replace('/^\s*@charset\s+["\'][^"\']*["\'];\s*/i', '', $content);
            if (preg_match('/[^\x00-\x7F]/', $content)) {
                $content = "@charset \"UTF-8\";\n" . $content;
            }
        }

        return $content;
    }
}