<?php

declare(strict_types=1);

namespace Core\Console;

final class Prompt
{
    public function ask(string $question): string
    {
        fwrite(STDOUT, $question);

        return trim((string) fgets(STDIN));
    }

    /** Saisie masquée (stty). Refuse de continuer si le masquage est impossible. */
    public function secret(string $question): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return $this->readWindowsSecret($question);
        }

        fwrite(STDOUT, $question);
        exec('stty -echo 2>/dev/null', $output, $status);
        if ($status !== 0) {
            throw new \RuntimeException('Impossible de masquer la saisie du mot de passe sur ce terminal.');
        }

        try {
            $value = (string) fgets(STDIN);
        } finally {
            exec('stty echo 2>/dev/null');
            fwrite(STDOUT, PHP_EOL);
        }

        return rtrim($value, "\r\n");
    }

    private function readWindowsSecret(string $question): string
    {
        $prompt = str_replace("'", "''", $question);
        $script = '$secret = Read-Host -Prompt ' . "'" . $prompt . "' -AsSecureString; "
            . '$pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secret); '
            . 'try { [Console]::Out.Write([Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)) } '
            . 'finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer) }';
        $pipes = [];
        $process = proc_open(
            ['powershell.exe', '-NoLogo', '-NoProfile', '-Command', $script],
            [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes,
            null,
            null,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Impossible de démarrer la saisie sécurisée PowerShell.');
        }

        $value = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0 || $value === false) {
            throw new \RuntimeException('La saisie sécurisée PowerShell a échoué.');
        }

        return rtrim($value, "\r\n");
    }

    public function confirm(string $question): bool
    {
        return in_array(strtolower($this->ask($question . ' [y/N] ')), ['y', 'yes', 'o', 'oui'], true);
    }
}
