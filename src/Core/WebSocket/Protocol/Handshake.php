<?php

declare(strict_types=1);

namespace Core\WebSocket\Protocol;

use Core\Http\Request;
use Core\Http\Response;
use Core\WebSocket\WebSocketConfig;

/**
 * Analyse et validation stricte de la requête d'upgrade HTTP/1.1 (RFC 6455 §4.2).
 */
final class Handshake
{
    private const GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';

    /** En-têtes qui ne doivent apparaître qu'une fois (ambiguïté = rejet). */
    private const SINGLE = ['host', 'origin', 'sec-websocket-key', 'sec-websocket-version', 'content-length', 'authorization', 'upgrade'];

    private const MAX_HEADERS = 64;

    /**
     * @return array{target: string, headers: array<string, string>} noms en minuscules
     * @throws HandshakeException
     */
    public static function parse(string $head): array
    {
        $lines = explode("\r\n", $head);
        $first = array_shift($lines);

        if (preg_match('#^([A-Z]{1,16}) (\S{1,2048}) HTTP/1\.1$#D', (string) $first, $m) !== 1) {
            throw new HandshakeException(400, 'Bad Request');
        }

        if ($m[1] !== 'GET') {
            throw new HandshakeException(405, 'Method Not Allowed', ['Allow' => 'GET']);
        }

        if ($m[2][0] !== '/') {
            throw new HandshakeException(400, 'Bad Request');
        }

        if (count($lines) > self::MAX_HEADERS) {
            throw new HandshakeException(431, 'Request Header Fields Too Large');
        }

        $headers = [];

        foreach ($lines as $line) {
            if (preg_match('/^([!#$%&\'*+.^_`|~0-9A-Za-z-]+):[ \t]*(.*?)[ \t]*$/D', $line, $h) !== 1
                || preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $h[2]) === 1
            ) {
                throw new HandshakeException(400, 'Bad Request');
            }

            $name = strtolower($h[1]);

            if (isset($headers[$name])) {
                if (in_array($name, self::SINGLE, true)) {
                    throw new HandshakeException(400, 'Bad Request');
                }
                $headers[$name] .= ', ' . $h[2];
            } else {
                $headers[$name] = $h[2];
            }
        }

        if (!isset($headers['host']) || isset($headers['transfer-encoding'])
            || (isset($headers['content-length']) && $headers['content-length'] !== '0')
        ) {
            throw new HandshakeException(400, 'Bad Request');
        }

        return ['target' => $m[2], 'headers' => $headers];
    }

    /**
     * @param array{target: string, headers: array<string, string>} $parsed
     */
    public static function buildRequest(array $parsed, string $clientIp): Request
    {
        $server = [
            'REQUEST_METHOD'  => 'GET',
            'REQUEST_URI'     => $parsed['target'],
            'SERVER_PROTOCOL' => 'HTTP/1.1',
            'REMOTE_ADDR'     => $clientIp,
        ];

        foreach ($parsed['headers'] as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server[($key === 'CONTENT_TYPE' || $key === 'CONTENT_LENGTH') ? $key : 'HTTP_' . $key] = $value;
        }

        $queryString = (string) parse_url($parsed['target'], PHP_URL_QUERY);
        $query       = [];
        parse_str($queryString, $query);

        return new Request(
            query: $query,
            server: $server,
            cookies: self::parseCookies($parsed['headers']['cookie'] ?? ''),
            content: '', // jamais php://input : on est dans un processus long
        );
    }

    /**
     * @return string La clé Sec-WebSocket-Key validée.
     * @throws HandshakeException
     */
    public static function validate(Request $request, WebSocketConfig $config): string
    {
        if (!self::hasToken($request->header('Upgrade'), 'websocket')
            || !self::hasToken($request->header('Connection'), 'upgrade')
        ) {
            throw new HandshakeException(426, 'Upgrade Required', ['Upgrade' => 'websocket']);
        }

        if ($request->header('Sec-WebSocket-Version') !== '13') {
            throw new HandshakeException(426, 'Upgrade Required', ['Sec-WebSocket-Version' => '13']);
        }

        $key = $request->header('Sec-WebSocket-Key');

        if ($key === null || preg_match('#^[A-Za-z0-9+/]{22}==$#D', $key) !== 1
            || strlen((string) base64_decode($key, true)) !== 16
        ) {
            throw new HandshakeException(400, 'Bad Request');
        }

        if (!self::originAllowed($request->header('Origin'), $config)) {
            throw new HandshakeException(403, 'Forbidden');
        }

        return $key;
    }

    public static function switchingProtocols(string $key): string
    {
        return "HTTP/1.1 101 Switching Protocols\r\n"
            . "Upgrade: websocket\r\n"
            . "Connection: Upgrade\r\n"
            . 'Sec-WebSocket-Accept: ' . base64_encode(sha1($key . self::GUID, true)) . "\r\n\r\n";
    }

    /** Sérialise une Response de refus (guard, limites…) pour le fil. */
    public static function toWire(Response $response): string
    {
        $response->prepare();
        $response->withHeader('Connection', 'close');

        $body = $response->getContent();
        $body = is_string($body) ? $body : '';

        $out = sprintf("HTTP/1.1 %d %s\r\n", $response->getStatusCode(), $response->getStatusText());

        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                $out .= $name . ': ' . str_replace(["\r", "\n"], '', $value) . "\r\n";
            }
        }

        return $out . "\r\n" . $body;
    }

    public static function rejection(HandshakeException $e): string
    {
        return self::toWire(new Response($e->getMessage(), $e->status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            ...$e->headers,
        ]));
    }

    private static function originAllowed(?string $origin, WebSocketConfig $config): bool
    {
        if ($origin === null || $origin === '') {
            return $config->allowMissingOrigin;
        }

        $origin = strtolower(rtrim($origin, '/'));

        foreach ($config->allowedOrigins as $allowed) {
            if ($origin === strtolower(rtrim($allowed, '/'))) {
                return true;
            }
        }

        return false;
    }

    private static function hasToken(?string $header, string $token): bool
    {
        foreach (explode(',', strtolower((string) $header)) as $part) {
            if (trim($part) === $token) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private static function parseCookies(string $header): array
    {
        $cookies = [];

        foreach (array_slice(explode(';', $header), 0, 50) as $pair) {
            $pair = trim($pair);

            if ($pair === '' || !str_contains($pair, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $pair, 2);
            $name = rawurldecode(trim($name));

            if ($name !== '' && !isset($cookies[$name])) {
                $cookies[$name] = rawurldecode(trim($value, " \t\""));
            }
        }

        return $cookies;
    }
}
