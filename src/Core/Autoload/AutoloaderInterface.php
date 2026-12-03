<?php

declare(strict_types=1);

namespace Core\Autoload;

interface AutoloaderInterface
{
    /**
     * Enregistre cet autoloader dans la pile spl_autoload_register().
     *
     * @param bool $prepend Si true, place cet autoloader en tête de pile
     *        (il sera consulté avant les autoloaders déjà enregistrés).
     */
    public function register(bool $prepend = false): bool;

    /**
     * Retire cet autoloader de la pile. Sans effet s'il n'était pas enregistré.
     */
    public function unregister(): bool;
}