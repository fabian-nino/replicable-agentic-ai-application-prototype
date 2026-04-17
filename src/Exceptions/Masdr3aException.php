<?php declare(strict_types=1);

namespace App\Exceptions;

use App\Interfaces\Masdr3aExceptionsInterface;
use Exception;

abstract class Masdr3aException extends Exception implements Masdr3aExceptionsInterface
{

    abstract function getLocation(): string;
}