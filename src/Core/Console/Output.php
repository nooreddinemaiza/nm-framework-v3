<?php

declare(strict_types=1);

namespace Core\Console;

final class Output
{
    /**
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(
        private $stdout = STDOUT,
        private $stderr = STDERR,
    ) {
    }

    public function line(string $message = ''): void
    {
        fwrite($this->stdout, $message . PHP_EOL);
    }

    public function info(string $message): void
    {
        fwrite($this->stdout, "\033[32m" . $message . "\033[0m" . PHP_EOL);
    }

    public function warn(string $message): void
    {
        fwrite($this->stdout, "\033[33m" . $message . "\033[0m" . PHP_EOL);
    }

    public function error(string $message): void
    {
        fwrite($this->stderr, "\033[31m" . $message . "\033[0m" . PHP_EOL);
    }
}