<?php

declare(strict_types=1);

namespace Core\Database\Grammar;

/**
 * MySqlGrammar — implémentation de référence pour MySQL/MariaDB.
 *
 * Sert aussi de modèle pour PostgresGrammar / SqliteGrammar : la seule
 * différence entre dialectes tient généralement au caractère d'échappement
 * des identifiants (backtick pour MySQL, guillemet double pour Postgres/SQLite)
 * et, éventuellement, à la syntaxe LIMIT/OFFSET ou au support de RETURNING.
 */
class MySqlGrammar extends Grammar
{

}