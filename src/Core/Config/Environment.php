<?php

declare(strict_types=1);

namespace Core\Config;

use Core\Config\Contracts\BackupManagerInterface;
use Core\Config\Contracts\DefaultVariablesProviderInterface;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Config\Contracts\EnvValueFormatterInterface;
use Core\Config\Contracts\EnvValueParserInterface;
use Core\Config\Defaults\DefaultVariablesProvider;
use Core\Config\Enum\FileType;
use Core\Config\Exceptions\EnvFileNotFoundException;
use Core\Config\Exceptions\EnvFileNotReadableException;
use Core\Config\Exceptions\InvalidVariableNameException;
use Core\Config\Parsing\EnvValueFormatter;
use Core\Config\Parsing\EnvValueParser;
use Core\Debug\Debug;
use Core\Filesystem\FileInterface;
use Core\Filesystem\FileReaderInterface;
use Core\Filesystem\FileWriterInterface;
use Core\Logging\LoggerInterface;
use Core\Security\TokenGenerator;
use Throwable;

/**
 * Gestion d'un fichier .env : chargement, lecture/écriture typées,
 * sauvegarde atomique avec backup automatique.
 *
 * Toutes les responsabilités annexes (parsing, formatage, backup,
 * valeurs par défaut) sont déléguées à des collaborateurs injectables,
 * ce qui permet de faire évoluer chaque aspect indépendamment
 * (ex : brancher un backup S3, un parser YAML...) sans toucher
 * cette classe ni casser l'API publique (EnvironmentInterface).
 */
final class Environment implements EnvironmentInterface
{
    /** @var array<string, string> */
    private array $variables = [];

    /** @var array<int, string> */
    private array $comments = [];

    private bool $loaded = false;

    /** @var array<string, list<callable>> */
    private array $listeners = [];

    private readonly BackupManagerInterface $backupManager;

    public function __construct(
        private readonly FileInterface $files,
        private readonly FileReaderInterface $reader,
        private readonly FileWriterInterface $writer,
        private readonly ?LoggerInterface $logger = null,
        private readonly string $fileType = FileType::Config->value,
        private readonly string $fileName = '.env',
        private readonly EnvValueParserInterface $parser = new EnvValueParser(),
        private readonly EnvValueFormatterInterface $formatter = new EnvValueFormatter(),
        private readonly DefaultVariablesProviderInterface $defaultsProvider = new DefaultVariablesProvider(new TokenGenerator),
        ?BackupManagerInterface $backupManager = null,
    ) {
        $this->backupManager = $backupManager ?? new \Core\Config\Backup\FileBackupManager(
            files: $this->files,
            reader: $this->reader,
            writer: $this->writer,
            sourceFileType: $this->fileType,
            sourceFileName: $this->fileName,
            logger: $this->logger,
        );

        $this->bootstrap();
    }

    /**
     * Enregistre un écouteur pour un évènement du cycle de vie
     * ('loaded', 'saved', 'created', 'restored', 'error').
     */
    public function on(string $event, callable $listener): static
    {
        $this->listeners[$event][] = $listener;

        return $this;
    }

    /**
     * S'assure qu'un fichier .env exploitable existe (restauré depuis backup,
     * ou créé avec les valeurs par défaut), puis crée un backup initial.
     */
    private function bootstrap(): void
    {
        if (!$this->files->exists($this->fileType, $this->fileName)) {
            if ($this->backupManager->exists()) {
                $this->backupManager->restore();
                $this->logger?->info('Fichier .env restauré depuis backup');
                $this->emit('restored');
            } else {
                $this->createDefault();
                $this->logger?->info('Fichier .env créé avec les valeurs par défaut');
                $this->emit('created');
            }

            $this->load();
        }

        if ($this->files->exists($this->fileType, $this->fileName) && !$this->backupManager->exists()) {
            $this->backupManager->backup();
        }
    }

    /**
     * Crée un fichier .env avec les valeurs par défaut fournies par le provider.
     */
    private function createDefault(): void
    {
        $keys = [];
        if (function_exists('app')) {
            $keys = app()->config('env_keys', []);
        }
        $defaults = $this->defaultsProvider->defaults($keys);

        $this->writer->write($this->fileType, $this->fileName, $this->render($defaults));

        $this->variables = $defaults;
        foreach ($defaults as $key => $value) {
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
        $this->loaded = true;
    }

    public function createDefaultFile(): bool
    {
        try {
            $this->createDefault();

            return true;
        } catch (Throwable $e) {
            $this->logger?->error('Erreur lors de la création du fichier .env par défaut', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Met à jour un sous-ensemble des valeurs par défaut et réécrit le fichier.
     *
     * @param array<string, string> $overrides
     */
    public function setDefaults(array $overrides): static
    {
        $defaults = $this->defaultsProvider->defaults();

        foreach ($overrides as $key => $value) {
            if (array_key_exists($key, $defaults)) {
                $defaults[$key] = $value;
            }
        }

        $this->writer->write($this->fileType, $this->fileName, $this->render($defaults));
        $this->load();

        return $this;
    }

    public function load(): static
    {
        try {
            $path = $this->files->getPath($this->fileType, $this->fileName);

            if (!$this->files->exists($this->fileType, $this->fileName)) {
                throw EnvFileNotFoundException::atPath($path);
            }

            if (!$this->files->isReadable($this->fileType, $this->fileName)) {
                throw EnvFileNotReadableException::atPath($path);
            }

            $lines = $this->reader->readAllLines($this->fileType, $this->fileName, true);

            $this->variables = [];
            $this->comments = [];

            foreach ($lines as $lineNumber => $line) {
                $trimmed = trim($line);

                if ($this->parser->isComment($trimmed)) {
                    $this->comments[$lineNumber] = $trimmed;
                    continue;
                }

                $parsed = $this->parser->parseLine($trimmed);
                if ($parsed === null) {
                    continue;
                }

                if (!$this->parser->isValidVariableName($parsed['name'])) {
                    throw InvalidVariableNameException::forName($parsed['name'], $lineNumber + 1);
                }

                $this->variables[$parsed['name']] = $parsed['value'];
                $_ENV[$parsed['name']] = $parsed['value'];
                putenv("{$parsed['name']}={$parsed['value']}");
            }

            $this->loaded = true;
            $this->emit('loaded');
        } catch (Throwable $e) {
            $this->logger?->error('Erreur lors du chargement du .env', ['error' => $e->getMessage()]);
            $this->emit('error', $e);
            throw $e;
        }

        return $this;
    }

    public function reload(): static
    {
        $this->variables = [];
        $this->comments = [];
        $this->loaded = false;

        return $this->load();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensureLoaded();

        if (!array_key_exists($key, $this->variables)) {
            return $default;
        }

        return $this->cast($this->variables[$key]);
    }

    /**
     * Convertit une valeur brute du .env (toujours une chaîne à ce stade)
     * vers son type PHP natif : booléens, null, chaîne vide, entiers,
     * flottants. Utilisé par get() pour que les appelants (ex: env())
     * reçoivent des types exploitables directement, sans caster eux-mêmes.
     */
    private function cast(string $value): mixed
    {
        $trimmed = trim($value);

        // Retire d'éventuels guillemets restants ("valeur" / 'valeur').
        if (strlen($trimmed) >= 2) {
            $first = $trimmed[0];
            $last = $trimmed[strlen($trimmed) - 1];

            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $trimmed = substr($trimmed, 1, -1);
            }
        }

        return match (strtolower($trimmed)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => match (true) {
                    preg_match('/^-?\d+$/', $trimmed) === 1 => (int) $trimmed,
                    preg_match('/^-?\d*\.\d+$/', $trimmed) === 1 => (float) $trimmed,
                    default => $trimmed,
                },
        };
    }
    public function getBool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public function getInt(string $key, int $default = 0): int
    {
        $value = $this->get($key);

        return $value !== null && is_numeric($value) ? (int) $value : $default;
    }

    public function set(string $key, string $value): static
    {
        $this->ensureLoaded();

        if (!$this->parser->isValidVariableName($key)) {
            throw InvalidVariableNameException::forName($key);
        }

        $this->variables[$key] = $value;
        $_ENV[$key] = $value;
        putenv("{$key}={$value}");

        return $this;
    }

    public function has(string $key): bool
    {
        $this->ensureLoaded();

        return isset($this->variables[$key]);
    }

    public function all(): array
    {
        $this->ensureLoaded();

        return $this->variables;
    }

    public function save(): bool
    {
        $this->ensureLoaded();

        try {
            $this->backupManager->backup();

            $content = $this->renderWithComments();
            $this->writer->write($this->fileType, $this->fileName, $content);

            $this->logger?->info('Fichier .env sauvegardé', ['count' => count($this->variables)]);
            $this->emit('saved');

            $this->backupManager->delete();

            return true;
        } catch (Throwable $e) {
            $this->logger?->error('Erreur lors de la sauvegarde du .env', ['error' => $e->getMessage()]);
            $this->emit('error', $e);

            $this->backupManager->restore();
            throw $e;
        }
    }

    public function delete(string $key): static
    {
        $this->ensureLoaded();

        unset($this->variables[$key], $_ENV[$key]);
        putenv($key);

        return $this;
    }

    public function create(array $variables = []): bool
    {
        $this->variables = $variables;
        $this->loaded = true;

        return $this->save();
    }

    public function merge(array $variables): static
    {
        $this->ensureLoaded();

        foreach ($variables as $key => $value) {
            $this->set($key, $value);
        }

        return $this;
    }

    public function toArray(): array
    {
        return $this->all();
    }

    public function clear(): static
    {
        foreach (array_keys($this->variables) as $key) {
            unset($_ENV[$key]);
            putenv($key);
        }

        $this->variables = [];
        $this->comments = [];
        $this->loaded = false;

        return $this;
    }
    /**
     * Summary of deleteKeys
     * @param array $keys [string]
     * @return Environment
     */
    public function deleteKeys(array $keys = []): static
    {
        if (!$keys)
            $this->clear();

        foreach (array_values($keys) as $key) {
            if ($this->has($key))
                $this->delete((string) $key);
        }

        return $this;
    }

    public function exists(): bool
    {
        return $this->files->exists($this->fileType, $this->fileName);
    }

    public function isLoaded(): bool
    {
        return $this->loaded;
    }

    public function getFilePath(): string
    {
        return $this->files->getPath($this->fileType, $this->fileName);
    }

    private function ensureLoaded(): void
    {
        if (!$this->loaded) {
            $this->load();
        }
    }

    /**
     * @param array<string, string> $variables
     */
    private function render(array $variables): string
    {
        $content = "# Environnement\n";
        $content .= '# Généré automatiquement le ' . date('Y-m-d H:i:s') . "\n\n";

        foreach ($variables as $key => $value) {
            $content .= $this->formatter->formatLine($key, $value);
        }

        return $content;
    }

    private function renderWithComments(): string
    {
        $content = '';
        $maxLine = max([...array_keys($this->comments), 0]);

        for ($i = 0; $i <= $maxLine; $i++) {
            if (isset($this->comments[$i])) {
                $content .= $this->comments[$i] . "\n";
            }
        }

        foreach ($this->variables as $key => $value) {
            $content .= $this->formatter->formatLine($key, $value);
        }

        return $content;
    }

    private function emit(string $event, mixed $payload = null): void
    {
        foreach ($this->listeners[$event] ?? [] as $listener) {
            $listener($payload);
        }
    }
}
