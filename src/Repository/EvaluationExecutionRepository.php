<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EvaluationExecution>
 */
class EvaluationExecutionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EvaluationExecution::class);
    }

    /**
     * @return EvaluationExecution[]
     */
    public function findByRun(EvaluationRun $run): array
    {
        return $this->createQueryBuilder('execution')
            ->andWhere('execution.evaluationRun = :run')
            ->setParameter('run', $run)
            ->orderBy('execution.ordinalPosition', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
