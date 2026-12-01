<?php

namespace App\Repository;

use App\Entity\Loan;
use App\Entity\Penalty;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Penalty> */
class PenaltyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Penalty::class);
    }

    public function findOneForLoan(Loan $loan): ?Penalty
    {
        return $this->findOneBy(['loan' => $loan]);
    }
}
