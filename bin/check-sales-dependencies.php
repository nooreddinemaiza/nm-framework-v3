<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$scanRoots = [
    $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'App' . DIRECTORY_SEPARATOR . 'Sales',
    $root . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'App' . DIRECTORY_SEPARATOR . 'Controllers' . DIRECTORY_SEPARATOR . 'SalesDashboardController.php',
    $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'sales',
    $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'dashboard' . DIRECTORY_SEPARATOR . 'sales.view.php',
    $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'sales',
    $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'styles' . DIRECTORY_SEPARATOR . 'sales',
    $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'sales',
    $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'sales',
];
$extensions = ['php', 'js', 'mjs', 'css', 'html', 'phtml'];
$rules = [
    'Composer/package bootstrap' => '/(?:vendor[\\\\\/]autoload\.php|packagist\.org|composer\s+require)/i',
    'Hard-coded remote URL' => '/https?:\/\//i',
    'External PHP namespace import' => '/^\s*use\s+(?!App\\\\|Core\\\\|(?:Closure|DateTimeImmutable|DateTimeZone|InvalidArgumentException|LogicException|OverflowException|PDO|PDOException|RuntimeException|Throwable)(?:\s+as\s+[^;]+)?\s*;)[^;]+;/m',
    'Non-relative JavaScript import' => '/^\s*import\s+(?:[^;\r\n]*?\s+from\s+)?[\'"](?:@[^\'"]+|[A-Za-z][A-Za-z0-9_-]*)(?:\/[^\'"]*)?[\'"]/m',
    'Non-relative CSS import' => '/@import\s+[\'"](?:https?:|@|[A-Za-z])/i',
    'Unsafe PHP deserialization' => '/\bunserialize\s*\(/',
    'Non-relative Node require' => '/\brequire\s*\(\s*[\'"](?:@[^\'"]+|[A-Za-z][A-Za-z0-9_-]*)(?:\/[^\'"]*)?[\'"]\s*\)/',
];

$violations = [];
foreach ($scanRoots as $scanRoot) {
    if (is_file($scanRoot)) {
        $files = [$scanRoot];
    } elseif (is_dir($scanRoot)) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($scanRoot, FilesystemIterator::SKIP_DOTS)
        );
    } else {
        continue;
    }
    foreach ($files as $file) {
        $filePath = $file instanceof SplFileInfo ? $file->getPathname() : $file;
        if (!is_file($filePath) || !in_array(strtolower(pathinfo($filePath, PATHINFO_EXTENSION)), $extensions, true)) {
            continue;
        }
        $contents = file_get_contents($filePath);
        if ($contents === false) {
            fwrite(STDERR, "Cannot read service file: {$filePath}\n");
            exit(2);
        }
        foreach ($rules as $description => $pattern) {
            if (preg_match($pattern, $contents) === 1) {
                $violations[] = $description . ': ' . substr($filePath, strlen($root) + 1);
            }
        }
    }
}

if ($violations !== []) {
    fwrite(STDERR, "Sales dependency check failed:\n - " . implode("\n - ", $violations) . "\n");
    exit(1);
}

fwrite(STDOUT, "Sales dependency check passed (no external dependency patterns found).\n");
