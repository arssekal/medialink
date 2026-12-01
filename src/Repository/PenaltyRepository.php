<?php

namespace App\Repository;

use App\Entity\Loan;
use App\Entity\MemberProfile;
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

    /** @return list<Penalty> */
    public function findAllForMember(MemberProfile $memberProfile): array
    {
        return $this->createQueryBuilder('penalty')
            ->innerJoin('penalty.loan', 'loan')
            ->where('loan.memberProfile = :member')
            ->setParameter('member', $memberProfile)
            ->orderBy('penalty.assessedAt', 'DESC')
            ->addOrderBy('penalty.id', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
