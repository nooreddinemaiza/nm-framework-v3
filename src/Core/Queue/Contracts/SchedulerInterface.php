<?php

declare(strict_types=1);

namespace Core\Scheduler\Contracts;

use Core\Scheduler\Schedule;

interface SchedulerInterface
{
    public function schedule(Schedule $schedule): void;

    public function run(): void;
}