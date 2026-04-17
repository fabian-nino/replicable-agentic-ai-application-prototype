<?php declare(strict_types=1);

namespace App\Layers\Executive\Event;

use App\Interfaces\Masdr3aErrorInterface;
use App\Interfaces\Masdr3aExceptionsInterface;
use Symfony\Contracts\EventDispatcher\Event;

class SupervisorErrorEvent extends Event implements Masdr3aErrorInterface
{
    public const NAME = 'supervisor.error.received';

    public function __construct(
        private readonly \Throwable $error,
    ) {}

    public function getMessage(): string
    {
        $errorType = get_class($this->error);
        $location = "";

        if ($this->error instanceof Masdr3aExceptionsInterface)
        {
            $location = $this->error->getLocation() . ":";
        }

        $errorMessage = $this->error->getMessage();

        return "CRITICAL ERROR: {$location} {$errorType}: {$errorMessage}";
    }
}