<?php declare(strict_types=1);

namespace App\Layers\Saga;

enum SagaLogEventLabels: string
{
    case INIT = 'init';
    case LOG = 'log';
    case RESPONSE = 'response';
    case ERROR = 'error';
    case COMPLETED = 'completed';
    case STARTED = 'started';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case REJECTED = 'rejected';
    case PENDING = 'pending';
    case RESOLVED = 'resolved';
    case REJECTED_WITH_ERROR = 'rejected_with_error';
    case REJECTED_WITH_CANCEL = 'rejected_with_cancel';
    case REJECTED_WITH_TIMEOUT = 'rejected_with_timeout';
    case REJECTED_WITH_ABORT = 'rejected_with_abort';
    case REJECTED_WITH_FAILURE = 'rejected_with_failure';
    case REJECTED_WITH_EXCEPTION = 'rejected_with_exception';
    case CARD_REGISTERED = 'card_registered';
    case RULE_REGISTERED = 'rule_registered';
    case STATE_UPDATE = 'state_update';
    case LOCK = 'lock';
    case WORKER_AGENT_EXECUTION = 'worker_agent_execution';
    case WORKER_AGENT_EXECUTION_RESULT = 'worker_agent_execution_result';

    case SUPERVISOR_EXECUTION = 'supervisor_execution';
    case SUPERVISOR_EXECUTION_RESULT = 'supervisor_execution_result';

    case MCP_EXECUTION = 'mcp_execution';
    case MCP_EXECUTION_ERROR = 'mcp_execution_error';
    case MCP_EXECUTION_RESULT = 'mcp_execution_result';

    case SYSTEM_BOOT = 'system_boot';
}
