<?php

declare(strict_types=1);

namespace Core\Exceptions;

use Core\Debug\Debugger;
use Core\Exceptions\Http\BadHttpRequestException;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\ForbiddenHttpException;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\HttpException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\Http\TooManyRequestsException;
use Core\Exceptions\Http\UnauthorizedHttpException;
use Core\Exceptions\Http\UnprocessableEntityException;
use Core\Http\JsonResponse;
use Core\Http\Request;
use Core\Http\Response;
use Core\Logging\LoggerInterface;
use Core\Routing\MethodNotAllowedException;
use Core\Routing\RouteNotFoundException;
use Core\View\ViewFactory;
use Throwable;

final class ExceptionHandler implements ExceptionHandlerInterface
{
    /** @var array<class-string<Throwable>, int> */
    private array $statusMap = [
        RouteNotFoundException::class => 404,
        MethodNotAllowedException::class => 405,
        ForbiddenHttpException::class => 403,
        TooManyRequestsException::class => 429,
        UnprocessableEntityException::class => 422,
        UnauthorizedHttpException::class => 401,
        NotFoundHttpException::class => 404,
        GateException::class => 403,
        BadHttpRequestException::class => 308,
        FailedProcessingException::class => 500,
    ];

    public function __construct(
        private readonly ?LoggerInterface $logger = null,
        private ?ViewFactory $views = null,
        private bool $debug = false,
        private readonly ?Debugger $debugger = null,
    ) {
    }
    public function setDebug(bool $enabled): void
    {
        $this->debug = $enabled;
    }
    public function setViewFactory(ViewFactory $views): void
    {
        $this->views = $views;
    }
    /**
     * Enregistre (ou écrase) le code HTTP associé à une classe d'exception donnée.
     *
     * @param class-string<Throwable> $exceptionClass
     */
    public function map(string $exceptionClass, int $statusCode): void
    {
        $this->statusMap[$exceptionClass] = $statusCode;
    }

    public function render(Request $request, Throwable $exception): Response
    {
        $this->report($exception);

        $statusCode = $this->resolveStatusCode($exception);
        $headers = $this->resolveHeaders($exception);
        return $request->isJson() || $request->wantsJson()
            ? $this->renderJson($exception, $statusCode, $headers)
            : $this->renderHtml($exception, $request, $statusCode, $headers);
    }

    private function report(Throwable $exception): void
    {
        $this->logger?->error($exception->getMessage(), [
            'exception' => $exception::class,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);
    }

    private function resolveStatusCode(Throwable $exception): int
    {
        if ($exception instanceof HttpException) {
            return $exception->getStatusCode();
        }

        foreach ($this->statusMap as $class => $status) {
            if ($exception instanceof $class) {
                return $status;
            }
        }

        return 500;
    }

    /**
     * @return array<string, string>
     */
    private function resolveHeaders(Throwable $exception): array
    {
        if ($exception instanceof HttpException) {
            return $exception->getHeaders();
        }

        if ($exception instanceof MethodNotAllowedException) {
            return ['Allow' => implode(', ', $exception->getAllowedMethods())];
        }

        return [];
    }

    /**
     * @param array<string, string> $headers
     */
    private function renderJson(Throwable $exception, int $statusCode, array $headers): Response
    {
        $payload = [
            'errors' => [$exception->getMessage() ?? $this->publicMessage($exception, $statusCode)],
            'status' => false
        ];

        if ($exception instanceof UnprocessableEntityException && $exception->getErrors() !== []) {
            $payload['errors'] = $exception->getErrors();
        }

        if ($this->debug) {
            $payload['exception'] = $exception::class;
            $payload['message'] = $exception->getMessage();
            $payload['file'] = $exception->getFile();
            $payload['line'] = $exception->getLine();
            $payload['trace'] = explode("\n", $exception->getTraceAsString());
        }
        $payload['success'] = false;

        return new JsonResponse($payload, $statusCode, $headers);
    }
    /**
     * @param array<string, string> $headers
     */
    private function renderHtml(Throwable $exception, Request $request, int $statusCode, array $headers): Response
    {
        // Utilisation du Debugger pour le rendu HTML
        if ($this->debug) {
            // En mode debug, on utilise le Debugger qui affiche les détails complets
            if ($this->views instanceof ViewFactory) {
                $snippet = $this->renderSourceSnippet($exception->getFile(), $exception->getLine());
                $data = [
                    'exceptionClass' => $exception::class,
                    'previous' => $exception->getPrevious(),
                    'code' => $statusCode,
                    'message' => $exception->getMessage(),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                    'trace' => $exception->getTrace(),
                    'sourceSnippet' => $snippet,
                    'method' => $request->getMethod(),
                    'url' => $request->getPathInfo(),
                    'ip' => $request->getClientIp(),
                    'environment' => env('APP_ENV', 'nm-local'),
                    'withscripts' => false,

                ];
                $html = $this->views->renderWithLayout('app', 'errors.debug', $data);
            } else
                $html = $this->debugger->render($exception);
        } else {
            // En mode production, on utilise le rendu standard

            $data = [
                'statusCode' => $statusCode,
                'message' => $this->publicMessage($exception, $statusCode),
                'exception' => null,
                'withscripts' => false,
            ];
            $html = $this->views !== null
                ? $this->renderViaViewFactory($statusCode, $data)
                : null;

            $html ??= $this->renderFallbackHtml($statusCode, $data['message'], null);
        }

        $response = new Response($html, $statusCode);
        $response->withHeader('Content-Type', 'text/html; charset=utf-8');

        foreach ($headers as $name => $value) {
            $response->withHeader($name, $value);
        }

        return $response;
    }
    private function renderSourceSnippet(string $file, int $line, int $context = 5): string
    {
        if (!is_file($file)) {
            return '(fichier source indisponible)';
        }

        $lines = file($file);

        if ($lines === false) {
            return '(impossible de lire le fichier source)';
        }

        $start = max(0, $line - 1 - $context);
        $end = min(count($lines) - 1, $line - 1 + $context);

        $output = [];

        for ($i = $start; $i <= $end; $i++) {
            $number = $i + 1;
            $code = $this->escape(rtrim($lines[$i]));
            $prefixed = sprintf('<span class="line-number">%d</span>%s', $number, $code);
            $output[] = $number === $line ? "<span class=\"highlight\">{$prefixed}</span>" : $prefixed;
        }

        return implode("\n", $output);
    }
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    /**
     * @param array{statusCode: int, message: string, exception: Throwable|null} $data
     */
    private function renderViaViewFactory(int $statusCode, array $data): ?string
    {
        $specific = "errors.{$statusCode}";
        $generic = 'errors.error';

        $viewName = match (true) {
            $this->views->exists($specific) => $specific,
            $this->views->exists($generic) => $generic,
            default => null,
        };
        return $viewName !== null ? $this->views->render($viewName, $data) : null;
    }

    private function publicMessage(Throwable $exception, int $statusCode): string
    {
        if (in_array(get_class($exception), array_keys($this->statusMap))) {
            return $exception->getMessage();

        }
        return $this->defaultMessageFor($statusCode);
    }

    private function defaultMessageFor(int $statusCode): string
    {
        return match (true) {
            $statusCode === 401 => 'Authentification requise.',
            $statusCode === 403 => 'Accès interdit.',
            $statusCode === 404 => 'Ressources non trouvée.',
            $statusCode === 405 => 'Méthode non autorisée.',
            $statusCode === 422 => 'Les données envoyées sont invalides.',
            $statusCode === 429 => 'Trop de requêtes, veuillez réessayer plus tard.',
            $statusCode === 503 => "le service n'est pas disponible actuellement",
            $statusCode >= 500 => 'Une erreur interne est survenue.',
            default => 'Une erreur est survenue.',
        };
    }

    private function renderFallbackHtml(int $statusCode, string $message, ?Throwable $exception): string
    {
        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        $debugHtml = '';

        if ($exception !== null) {
            $details = $exception::class . ': ' . $exception->getMessage() . "\n" . $exception->getTraceAsString();
            $debugHtml = '<pre style="text-align:left;white-space:pre-wrap;background:#f5f5f5;padding:1rem;border-radius:4px;">'
                . htmlspecialchars($details, ENT_QUOTES, 'UTF-8')
                . '</pre>';
        }

        return <<<HTML
        <!DOCTYPE html>
        <html lang="fr">
        <head><meta charset="UTF-8"><title>Erreur {$statusCode}</title></head>
        <body style="font-family: sans-serif; text-align:center; padding: 4rem;">
            <h1>{$statusCode}</h1>
            <p>{$safeMessage}</p>
            {$debugHtml}
        </body>
        </html>
        HTML;
    }
}
