<?php

namespace Core\Filesystem;

use DateTimeInterface;
use Generator;

interface FileReaderInterface
{
    public function read(string $type, string $name): string;
    public function readAllLines(string $type, string $name, bool $skipEmpty = false): array;
    public function head(string $type, string $name, int $limit = 50): array;
    public function tail(string $type, string $name, int $limit = 50): array;
    public function slice(string $type, string $name, int $from, int $to): array;

    public function readLines(string $type, string $name, bool $skipEmpty = false): Generator;
    public function stream(string $type, string $name, int $chunkSize = 65536): Generator;
    public function search(string $type, string $name, string $pattern, bool $isRegex = false, int $contextLines = 0): Generator;
    public function filter(string $type, string $name, callable $predicate): Generator;

    public function readFiltered(string $type, string $name, LineFilter $filter): Generator;
    public function readFilteredArray(string $type, string $name, LineFilter $filter): array;
    public function countFiltered(string $type, string $name, LineFilter $filter): int;
    public function paginateFiltered(string $type, string $name, LineFilter $filter, int $page = 1, int $perPage = 50): array;

    public function readLogLevel(string $logName, string $level): Generator;
    public function readLogBetween(string $logName, DateTimeInterface $from, DateTimeInterface $to): Generator;
    public function countLines(string $type, string $name): int;
}