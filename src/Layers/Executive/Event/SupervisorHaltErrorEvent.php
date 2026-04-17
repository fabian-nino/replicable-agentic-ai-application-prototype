<?php declare(strict_types=1);

namespace App\Layers\Executive\Event;

use App\Interfaces\Masdr3aErrorInterface;
use Symfony\Contracts\EventDispatcher\Event;

class SupervisorHaltErrorEvent extends Event implements Masdr3aErrorInterface
{
    public const NAME = 'supervisor.error.received';

    public function __construct(
        private readonly \Throwable $error,
    ) {}

    public function getMessage(): string
    {
        $errorType = get_class($this->error);
        $errorMessage = $this->error->getMessage();

        return "CRITICAL ERROR: {$errorType}: {$errorMessage}";
    }
}