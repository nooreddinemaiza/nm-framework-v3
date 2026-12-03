<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Installation\InstallationInitializationManager;
use Core\Config\Contracts\EnvironmentInterface;
use Core\Console\{Command, Input, Output};

final class InstallationInitCommand extends Command
{
    public function __construct(
        private readonly InstallationInitializationManager $manager,
        private readonly EnvironmentInterface $environment,
    ) {}

    public function getName(): string { return 'install:init'; }
    public function getDescription(): string { return 'Initialise l\'installation (maintenance + identité console).'; }

    public function handle(Input $input, Output $output): int
    {
        $c = $this->manager->init();
        $url = rtrim((string) $this->environment->get('APP_URL', 'https://example.com'), '/') . '/?stat=install';
        $bar = str_repeat('=', 40);

        $output->line($bar);
        $output->line('       APPLICATION INITIALIZATION');
        $output->line($bar);
        $output->line();
        $output->line('Status: INITIALIZED');
        $output->line('Maintenance: ENABLED');
        $output->line();
        $output->line('Console credentials:');
        $output->line();
        $output->line('Username: ' . $c['username']);
        $output->line('Password: ' . $c['password']);
        $output->line();
        $output->warn('IMPORTANT: ces identifiants ne seront affichés qu\'une seule fois. Conservez-les en lieu sûr.');
        $output->line();
        $output->line('Installation methods:');
        $output->line('  1. CLI : php bin/console install:continue');
        $output->line('  2. Web : php bin/console install:web   (URL : ' . $url . ')');
        $output->line($bar);

        return 0;
    }
}
