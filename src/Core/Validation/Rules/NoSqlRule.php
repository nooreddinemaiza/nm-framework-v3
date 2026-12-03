<?php

declare(strict_types=1);

namespace Core\Validation\Rules;

/**
 * Heuristique anti-injection SQL par liste de motifs. Utile en défense en
 * profondeur (rejeter d'emblée une entrée grossièrement malveillante), mais
 * NE REMPLACE JAMAIS les requêtes préparées / paramétrées, qui restent la seule
 * protection fiable. Elle peut produire des faux positifs (un texte libre qui
 * contient « ; » ou « # ») et être contournée par un attaquant motivé.
 */
final class NoSqlRule extends AbstractEachRule
{
    private const PATTERNS = [
        '/(\bunion\b\s+(\ball\b\s+)?\bselect\b)/i',
        '/(\bor\b\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+[\'"]?)/i',
        '/(\band\b\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+[\'"]?)/i',
        '/(\bdrop\b\s+\btable\b)/i',
        '/(\binsert\b\s+\binto\b)/i',
        '/(\bdelete\b\s+\bfrom\b)/i',
        '/(\bupdate\b.*\bset\b)/i',
        '/(\bexec(ute)?\b\s*\(?\s*(s|x)p_\w+)/i',
        '/(\bxp_cmdshell\b)/i',
        '/(\bwaitfor\b\s+\bdelay\b)/i',
        '/(\bsleep\s*\()/i',
        '/(\bbenchmark\s*\()/i',
        '/(--|#|;|\/\*|\*\/)/',
    ];

    protected function check(mixed $value, array $data): bool
    {
        $text = self::str($value);

        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return false;
            }
        }

        return true;
    }

    protected function text(string $field): string
    {
        return "Le champ {$field} contient des caractères suspects";
    }
}
