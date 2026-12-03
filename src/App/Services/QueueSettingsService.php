<?php

declare(strict_types=1);

namespace App\Services;

use Core\Config\Contracts\EnvironmentInterface;
use Core\Exceptions\Http\FailedProcessingException;
use RuntimeException;

final class QueueSettingsService
{
    public function __construct(private readonly EnvironmentInterface $environment)
    {
    }

    public function isEnabled(): bool
    {
        return $this->environment->getBool('QUEUE_ON', false);
    }

    public function enable(): void
    {
        if (
            !$this->environment->getBool('DB_ON', false)
            || !$this->environment->getBool('DATABASE_SET', false)
        ) {
            throw new FailedProcessingException('Activez et configurez la base de données avant le service Queue.');
        }

        $settings = ['QUEUE_ON' => 'true'];
        if (strlen((string) $this->environment->get('QUEUE_SIGNING_KEY', '')) < 32) {
            $settings['QUEUE_SIGNING_KEY'] = bin2hex(random_bytes(32));
        }

        if (!$this->environment->merge($settings)->save()) {
            throw new RuntimeException('Impossible d’enregistrer la configuration Queue.');
        }
    }

    public function disable(): void
    {
        if (!$this->environment->set('QUEUE_ON', 'false')->save()) {
            throw new RuntimeException('Impossible de désactiver le service Queue.');
        }
    }
}
