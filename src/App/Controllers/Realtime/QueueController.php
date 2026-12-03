<?php

declare(strict_types=1);

namespace App\Controllers\Realtime;

use App\Controllers\Controller;
use App\Models\User;
use Core\Exceptions\Http\FailedProcessingException;
use Core\Exceptions\Http\GateException;
use Core\Exceptions\Http\NotFoundHttpException;
use Core\Exceptions\InputErrorException;
use Core\Exceptions\InvalidCredentianlsException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\SessionInterface;
use Core\Realtime\Models\RealtimeOrganization;
use Core\Realtime\Models\RealtimeQueue;
use Core\Support\Data\Data;
use Core\View\ViewFactory;

final class QueueController extends Controller
{
    public function __construct(
        private readonly ViewFactory $factory,
        private readonly SessionInterface $session,
    ) {
    }

}
