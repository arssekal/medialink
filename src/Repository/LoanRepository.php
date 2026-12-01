<?php

namespace App\Repository;

use App\Entity\Loan;
use App\Entity\MemberProfile;
use App\Entity\Copy;
use App\Enum\LoanStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Loan> */
class LoanRepository extends ServiceEntityRepository
{
    use RequiresActiveTransaction;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    public function findActiveForCopy(Copy $copy): ?Loan
    {
        return $this->findOneBy(['copy' => $copy, 'status' => LoanStatus::ACTIVE]);
    }

    public function findActiveForCopyForUpdate(Copy $copy): ?Loan
    {
        $this->assertActiveTransaction();

        $loan = $this->createQueryBuilder('loan')
            ->where('loan.copy = :copy')
            ->andWhere('loan.status = :active')
            ->setParameter('copy', $copy)
            ->setParameter('active', LoanStatus::ACTIVE->value)
            ->setMaxResults(1)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        if ($loan !== null) {
            $this->getEntityManager()->refresh($loan, LockMode::PESSIMISTIC_WRITE);
        }

        return $loan;
    }

    /** @return list<Loan> */
    public function findActiveForMember(MemberProfile $memberProfile): array
    {
        return $this->findBy(
            ['memberProfile' => $memberProfile, 'status' => LoanStatus::ACTIVE],
            ['dueAt' => 'ASC', 'id' => 'ASC'],
        );
    }

    /** @return list<Loan> */
    public function findHistoryForMember(MemberProfile $memberProfile): array
    {
        return $this->createQueryBuilder('loan')
            ->where('loan.memberProfile = :member')
            ->andWhere('loan.status != :active')
            ->setParameter('member', $memberProfile)
            ->setParameter('active', LoanStatus::ACTIVE->value)
            ->orderBy('loan.borrowedAt', 'DESC')
            ->addOrderBy('loan.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findForUpdate(int $id): ?Loan
    {
        $this->assertActiveTransaction();
        $loan = $this->getEntityManager()->find(Loan::class, $id);

        if ($loan !== null) {
            $this->getEntityManager()->refresh($loan, LockMode::PESSIMISTIC_WRITE);
        }

        return $loan;
    }
}
