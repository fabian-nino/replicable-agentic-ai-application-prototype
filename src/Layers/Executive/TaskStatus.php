<?php declare(strict_types=1);

namespace App\Layers\Executive;

enum TaskStatus: string
{
    case COMPLETED = 'COMPLETED';
    case FAILED = 'FAILED';
    case PENDING = 'PENDING';
    case RUNNING = 'RUNNING';
    case SUCCESS = 'SUCCESS';
}
