<?php

namespace Core\Filesystem;

interface FileWriterInterface
{
    public function write(string $type, string $name, string $content): bool;
    public function append(string $type, string $name, string $content): bool;
    public function appendLine(string $type, string $name, string $line, bool $unique = false): bool;
    public function prepend(string $type, string $name, string $content): bool;
    public function insertLine(string $type, string $name, string $line, string|int $position = 'last'): bool;

    public function replace(string $type, string $name, string $search, string $replacement): bool;
    public function replaceRegex(string $type, string $name, string $pattern, string $replacement): bool;
    public function removeLines(string $type, string $name, callable $predicate): int;
    public function truncate(string $type, string $name): bool;

    public function rotateLog(string $logName, int $maxSize = 10485760, int $keepVersions = 5): bool;
    public function writeLog(string $logName, string $message, string $level = 'INFO', ?array $context = null): bool;
}