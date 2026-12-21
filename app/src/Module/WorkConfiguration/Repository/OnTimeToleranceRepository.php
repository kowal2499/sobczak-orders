<?php

namespace App\Module\WorkConfiguration\Repository;

use App\Module\WorkConfiguration\Entity\OnTimeTolerance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OnTimeTolerance>
 */
class OnTimeToleranceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OnTimeTolerance::class);
    }

    public function findCurrent(): ?OnTimeTolerance
    {
        return $this->findOneBy([], ['id' => 'ASC']);
    }

    public function save(OnTimeTolerance $tolerance): void
    {
        $this->getEntityManager()->persist($tolerance);
        $this->getEntityManager()->flush();
    }
}
