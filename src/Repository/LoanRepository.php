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

    /** @return list<Loan> */
    public function findActiveForMember(MemberProfile $memberProfile): array
    {
        return $this->findBy(
            ['memberProfile' => $memberProfile, 'status' => LoanStatus::ACTIVE],
            ['dueAt' => 'ASC', 'id' => 'ASC'],
        );
    }

    public function findForUpdate(int $id): ?Loan
    {
        $this->assertActiveTransaction();

        return $this->getEntityManager()->find(Loan::class, $id, LockMode::PESSIMISTIC_WRITE);
    }
}
