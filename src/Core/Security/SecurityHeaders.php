<?php

declare(strict_types=1);

namespace Core\Security;

use Core\Http\Response;

final class SecurityHeaders
{
    /**
     * @param array{
     *     frame_options?: string,
     *     referrer_policy?: string,
     *     hsts?: bool,
     *     hsts_max_age?: int,
     *     csp?: string,
     * } $options
     */
    public function __construct(private readonly array $options = [])
    {
    }

    /**
     * @return array<string, string>
     */
    public function build(): array
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => $this->options['frame_options'] ?? 'DENY',
            'Referrer-Policy'        => $this->options['referrer_policy'] ?? 'strict-origin-when-cross-origin',
        ];

        if (($this->options['hsts'] ?? true) === true) {
            $maxAge                              = $this->options['hsts_max_age'] ?? 31_536_000;
            $headers['Strict-Transport-Security'] = "max-age={$maxAge}; includeSubDomains";
        }

        if (isset($this->options['csp'])) {
            $headers['Content-Security-Policy'] = $this->options['csp'];
        }

        return $headers;
    }

    public function applyTo(Response $response): Response
    {
        foreach ($this->build() as $name => $value) {
            $response->withHeader($name, $value);
        }

        return $response;
    }
}