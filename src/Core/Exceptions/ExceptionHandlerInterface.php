<?php

declare(strict_types=1);

namespace Core\Exceptions;

use Core\Http\Request;
use Core\Http\Response;
use Core\View\ViewFactory;
use Throwable;

interface ExceptionHandlerInterface
{
    public function render(Request $request, Throwable $exception): Response;
    public function setDebug(bool $enabled): void;
    public function setViewFactory(ViewFactory $enabled): void;
}