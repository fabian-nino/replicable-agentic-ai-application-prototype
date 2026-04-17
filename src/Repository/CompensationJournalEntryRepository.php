<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\CompensationJournalEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<CompensationJournalEntry>
 */
class CompensationJournalEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CompensationJournalEntry::class);
    }

    /**
     * @return CompensationJournalEntry[]
     */
    public function findRollbackCandidates(Uuid $sessionId): array
    {
        return $this->createQueryBuilder('entry')
            ->andWhere('entry.sessionId = :sessionId')
            ->andWhere('entry.compensationStatus IN (:statuses)')
            ->setParameter('sessionId', $sessionId, 'uuid')
            ->setParameter('statuses', ['PENDING', 'ROLLBACK_PENDING'])
            ->orderBy('entry.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
