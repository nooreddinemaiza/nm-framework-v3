<?php

declare(strict_types=1);

namespace Core\Exceptions\Http;

use Exception;
use Throwable;

abstract class HttpException extends Exception
{
    /**
     * @param array<string, string> $errors
     */
    protected array $errors = [];
    /**
     * @param array<string, string> $headers
     */
    protected array $headers = [];
    public function __construct(
        protected readonly int $statusCode,
        string $message = '',
        array $headers = [],
        ?Throwable $previous = null,
        array $errors = []
    ) {
        parent::__construct($message, previous: $previous);
        $this->errors = $errors;
        $this->headers = $headers;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getErrors()
    {
        return $this->errors;
    }

    public function addError($field, $message)
    {
        $this->errors[$field] = $message;
        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }
    public function addHeader($field, $message)
    {
        $this->headers[$field] = $message;
        return $this;
    }

}
