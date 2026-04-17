<?php declare(strict_types=1);

namespace App\Exceptions;

use App\Interfaces\Masdr3aErrorInterface;
use App\Interfaces\Masdr3aExceptionsInterface;

class CriticalException extends Masdr3aException implements Masdr3aExceptionsInterface, Masdr3aErrorInterface
{
    public function __construct(
        private string $location,
        string $message = "Critical Exception"
    )
    {
        parent::__construct($message);
    }

    public function getLocation(): string
    {
        return $this->location . ": " . $this->location;
    }
}