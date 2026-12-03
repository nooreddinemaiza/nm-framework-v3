<?php

declare(strict_types=1);

namespace Core\Services\Registry;

final class ZipPackageExtractor
{
    private const MAX_ENTRIES = 10000;
    private const MAX_UNCOMPRESSED_BYTES = 83886080;
    private const MAX_FILE_BYTES = 33554432;

    public function extract(string $archivePath, string $destination, string $serviceId): void
    {
        $archiveSize = filesize($archivePath);
        if ($archiveSize === false || $archiveSize < 22 || $archiveSize > 104857600) {
            throw new RegistryException('La taille de l’archive du service est invalide.');
        }
        $data = file_get_contents($archivePath);
        if ($data === false || strlen($data) !== $archiveSize) {
            throw new RegistryException('Impossible de lire l’archive du service.');
        }

        $entries = $this->readDirectory($data);
        if (count($entries) > self::MAX_ENTRIES) {
            throw new RegistryException('L’archive contient trop d’entrées.');
        }
        if (!is_dir($destination) && !mkdir($destination, 0700, true) && !is_dir($destination)) {
            throw new RegistryException('Impossible de créer le répertoire temporaire d’extraction.');
        }
        $root = realpath($destination);
        if ($root === false || is_link($destination)) {
            throw new RegistryException('Le répertoire temporaire d’extraction est invalide.');
        }

        $seen = [];
        $totalBytes = 0;
        $hasManifest = false;
        foreach ($entries as $entry) {
            $name = $entry['name'];
            $isDirectory = $entry['directory'];
            $relative = $this->validateEntryName($name, $serviceId, $isDirectory);
            $key = strtolower($relative);
            if (isset($seen[$key])) {
                throw new RegistryException('L’archive contient des chemins dupliqués ou ambigus.');
            }
            $seen[$key] = true;

            if ($isDirectory) {
                $this->createDirectory($root, $relative);
                continue;
            }
            if ($entry['size'] > self::MAX_FILE_BYTES) {
                throw new RegistryException('Un fichier du paquet dépasse la taille maximale autorisée.');
            }
            $totalBytes += $entry['size'];
            if ($totalBytes > self::MAX_UNCOMPRESSED_BYTES) {
                throw new RegistryException('Le contenu décompressé dépasse la taille maximale autorisée.');
            }

            $content = $this->readEntry($data, $entry);
            $relativeToService = substr($relative, strlen($serviceId) + 1);
            if ($relativeToService === 'service.json') {
                $hasManifest = true;
            }
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $directory = dirname($path);
            $this->createDirectory($root, substr($relative, 0, strrpos($relative, '/')));
            if (file_exists($path) || is_link($path)) {
                throw new RegistryException('L’archive tente de remplacer un chemin déjà extrait.');
            }
            $written = file_put_contents($path, $content, LOCK_EX);
            if ($written === false || $written !== strlen($content) || !chmod($path, 0640)) {
                throw new RegistryException('Impossible d’écrire un fichier extrait du paquet.');
            }
        }

        if (!$hasManifest) {
            throw new RegistryException('Le paquet ne contient pas le manifeste service.json attendu.');
        }
        if (!is_dir($root . DIRECTORY_SEPARATOR . $serviceId)) {
            throw new RegistryException('L’archive ne contient pas de répertoire racine correspondant au service.');
        }
    }

    /**
     * @return list<array{name: string, directory: bool, method: int, flags: int, crc: int, compressed: int, size: int, offset: int, central_offset: int}>
     */
    private function readDirectory(string $data): array
    {
        $searchFrom = max(0, strlen($data) - 65557);
        $eocd = strrpos(substr($data, $searchFrom), "PK\x05\x06");
        if ($eocd === false) {
            throw new RegistryException('L’archive n’est pas un fichier ZIP valide.');
        }
        $eocdOffset = $searchFrom + $eocd;
        if ($eocdOffset + 22 > strlen($data)) {
            throw new RegistryException('La fin de l’archive ZIP est tronquée.');
        }
        $end = unpack('vdisk/vdirectory_disk/ventries_disk/ventries/Vdirectory_size/Vdirectory_offset/vcomment_length', substr($data, $eocdOffset + 4, 18));
        if (!is_array($end)
            || $end['disk'] !== 0
            || $end['directory_disk'] !== 0
            || $end['entries_disk'] !== $end['entries']
            || $end['entries'] === 0xffff
            || $end['directory_size'] === 0xffffffff
            || $end['directory_offset'] === 0xffffffff
            || $eocdOffset + 22 + $end['comment_length'] !== strlen($data)
            || $end['directory_offset'] + $end['directory_size'] > $eocdOffset) {
            throw new RegistryException('Le répertoire central ZIP est invalide ou utilise un format non pris en charge.');
        }

        $entries = [];
        $offset = $end['directory_offset'];
        $directoryEnd = $offset + $end['directory_size'];
        for ($index = 0; $index < $end['entries']; ++$index) {
            if ($offset + 46 > $directoryEnd || substr($data, $offset, 4) !== "PK\x01\x02") {
                throw new RegistryException('Une entrée du répertoire central ZIP est invalide.');
            }
            $header = unpack(
                'vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnamelen/vextralen/vcommentlen/vdisk/vinternal/Vexternal/Voffset',
                substr($data, $offset + 4, 42)
            );
            if (!is_array($header)
                || $header['disk'] !== 0
                || $header['compressed'] === 0xffffffff
                || $header['size'] === 0xffffffff
                || $header['offset'] === 0xffffffff
                || ($header['flags'] & 0x41) !== 0
                || !in_array($header['method'], [0, 8], true)) {
                throw new RegistryException('Une entrée ZIP est chiffrée ou utilise un format non pris en charge.');
            }

            $recordLength = 46 + $header['namelen'] + $header['extralen'] + $header['commentlen'];
            if ($offset + $recordLength > $directoryEnd) {
                throw new RegistryException('Une entrée du répertoire central ZIP est tronquée.');
            }
            $name = substr($data, $offset + 46, $header['namelen']);
            if ($name === '' || !preg_match('//u', $name)) {
                throw new RegistryException('Un nom de fichier ZIP est invalide.');
            }
            $host = $header['made'] >> 8;
            $fileType = ($header['external'] >> 16) & 0170000;
            $isDirectory = str_ends_with($name, '/');
            if ($host === 3 && $fileType !== 0) {
                if ($fileType === 0120000 || !in_array($fileType, [0100000, 0040000], true)) {
                    throw new RegistryException('Les liens symboliques et fichiers spéciaux sont interdits dans un paquet.');
                }
                if (($fileType === 0040000) !== $isDirectory) {
                    throw new RegistryException('Le type d’une entrée ZIP ne correspond pas à son nom.');
                }
                $isDirectory = $fileType === 0040000;
            }
            if ($isDirectory && ($header['size'] !== 0 || $header['compressed'] !== 0)) {
                throw new RegistryException('Une entrée de répertoire ZIP contient des données inattendues.');
            }

            $entries[] = [
                'name' => $name,
                'directory' => $isDirectory,
                'method' => $header['method'],
                'flags' => $header['flags'],
                'crc' => $header['crc'],
                'compressed' => $header['compressed'],
                'size' => $header['size'],
                'offset' => $header['offset'],
                'central_offset' => $end['directory_offset'],
            ];
            $offset += $recordLength;
        }
        if ($offset !== $directoryEnd) {
            throw new RegistryException('Le répertoire central ZIP contient des données inattendues.');
        }

        return $entries;
    }

    /**
     * @param array{name: string, directory: bool, method: int, flags: int, crc: int, compressed: int, size: int, offset: int, central_offset: int} $entry
     */
    private function readEntry(string $data, array $entry): string
    {
        $offset = $entry['offset'];
        if ($offset + 30 > strlen($data) || substr($data, $offset, 4) !== "PK\x03\x04") {
            throw new RegistryException('Une entrée ZIP ne possède pas d’en-tête local valide.');
        }
        $local = unpack('vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnamelen/vextralen', substr($data, $offset + 4, 26));
        if (!is_array($local)) {
            throw new RegistryException('L’en-tête local d’une entrée ZIP est invalide.');
        }
        $nameOffset = $offset + 30;
        $dataOffset = $nameOffset + $local['namelen'] + $local['extralen'];
        $dataEnd = $dataOffset + $entry['compressed'];
        if ($dataEnd > $entry['central_offset']
            || substr($data, $nameOffset, $local['namelen']) !== $entry['name']
            || $local['method'] !== $entry['method']
            || $local['flags'] !== $entry['flags']) {
            throw new RegistryException('Les en-têtes locaux et centraux de l’archive ZIP ne correspondent pas.');
        }
        if (($entry['flags'] & 0x08) === 0
            && ($local['crc'] !== $entry['crc']
                || $local['compressed'] !== $entry['compressed']
                || $local['size'] !== $entry['size'])) {
            throw new RegistryException('Les tailles ou l’empreinte déclarées dans l’archive ZIP sont incohérentes.');
        }

        $payload = substr($data, $dataOffset, $entry['compressed']);
        if ($entry['method'] === 0) {
            $contents = $payload;
        } else {
            if (!function_exists('gzinflate')) {
                throw new RegistryException('L’extension PHP zlib est requise pour extraire les entrées ZIP compressées.');
            }
            $contents = @gzinflate($payload, self::MAX_FILE_BYTES + 1);
            if ($contents === false) {
                throw new RegistryException('Impossible de décompresser un fichier du paquet.');
            }
        }
        if (strlen($contents) !== $entry['size']
            || strtolower(hash('crc32b', $contents)) !== sprintf('%08x', $entry['crc'])) {
            throw new RegistryException('Un fichier du paquet est tronqué ou son CRC est invalide.');
        }

        return $contents;
    }

    private function validateEntryName(string $name, string $serviceId, bool $isDirectory): string
    {
        if ($isDirectory) {
            $name = rtrim($name, '/');
        }
        if ($name === '' || str_contains($name, '\\') || str_contains($name, "\0")) {
            throw new RegistryException('Un chemin dans l’archive ZIP est invalide.');
        }
        $segments = explode('/', $name);
        foreach ($segments as $segment) {
            if ($segment === ''
                || $segment === '.'
                || $segment === '..'
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $segment) !== 1
                || str_ends_with($segment, '.')
                || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $segment) === 1) {
                throw new RegistryException('Un chemin de paquet n’est pas portable ou contient une traversée de répertoire.');
            }
        }
        if ($segments[0] !== $serviceId || count($segments) < 2) {
            throw new RegistryException('Chaque chemin du paquet doit être contenu sous le répertoire de son identifiant.');
        }

        return implode('/', $segments);
    }

    private function createDirectory(string $root, string $relative): void
    {
        $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $current = $root;
        foreach (explode('/', $relative) as $segment) {
            $current .= DIRECTORY_SEPARATOR . $segment;
            if (is_link($current)) {
                throw new RegistryException('Un chemin symbolique est interdit pendant l’extraction.');
            }
            if (!is_dir($current) && !mkdir($current, 0750) && !is_dir($current)) {
                throw new RegistryException('Impossible de créer un répertoire extrait du paquet.');
            }
        }
        $real = realpath($path);
        if ($real === false || !str_starts_with($real . DIRECTORY_SEPARATOR, rtrim($root, '/\\') . DIRECTORY_SEPARATOR)) {
            throw new RegistryException('Un répertoire extrait sort du répertoire temporaire.');
        }
    }
}
