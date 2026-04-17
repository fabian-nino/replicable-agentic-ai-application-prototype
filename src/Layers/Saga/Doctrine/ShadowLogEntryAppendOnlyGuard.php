<?php declare(strict_types=1);

namespace App\Layers\Saga\Doctrine;

use App\Entity\ShadowLogEntry;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;

#[AsDoctrineListener(event: 'onFlush')]
final class ShadowLogEntryAppendOnlyGuard
{
    public function onFlush(OnFlushEventArgs $event): void
    {
        $unitOfWork = $event->getObjectManager()->getUnitOfWork();

        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof ShadowLogEntry) {
                throw new \LogicException('ShadowLogEntry is append-only and cannot be updated.');
            }
        }

        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof ShadowLogEntry) {
                throw new \LogicException('ShadowLogEntry is append-only and cannot be deleted.');
            }
        }
    }
}
