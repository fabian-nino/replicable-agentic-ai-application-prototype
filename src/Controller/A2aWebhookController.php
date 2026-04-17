<?php declare(strict_types=1);

namespace App\Controller;

use App\Layers\Executive\Event\TaskCompletedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class A2aWebhookController extends AbstractController
{
    #[Route('/api/webhook/a2a-completion', name: 'a2a_webhook_completion', methods: ['POST'])]
    public function onTaskCompletion(
        Request $request,
        LoggerInterface $logger,
        EventDispatcherInterface $dispatcher
    ): JsonResponse
    {
        $payload = $request->toArray();
        $taskId = $payload['taskId'] ?? 'unknown';
        $status = $payload['status'] ?? 'UNKNOWN';
        $artifact = $payload['finalArtifact'] ?? '';

        $logger->info("========================================");
        $logger->info("[WEBHOOK_RECEIVED] Task ID: {$taskId}");
        $logger->info("[WEBHOOK_STATUS] {$status}");
        $logger->info("[WEBHOOK_ARTIFACT] \n{$artifact}");
        $logger->info("========================================");

        $dispatcher->dispatch(new TaskCompletedEvent($taskId, $status, $artifact));

        // 3. Acknowledge receipt to the Worker so it can cleanly terminate
        return new JsonResponse(['message' => 'Artifact received successfully.'], 200);
    }
}