<?php

namespace App\Repository;

use App\Entity\MemberProfile;
use App\Enum\LoanStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<MemberProfile> */
class MemberProfileRepository extends ServiceEntityRepository
{
    use RequiresActiveTransaction;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MemberProfile::class);
    }

    public function countActiveLoans(MemberProfile $memberProfile): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(loan.id) FROM App\Entity\Loan loan
             WHERE loan.memberProfile = :member AND loan.status = :status',
        )
            ->setParameter('member', $memberProfile)
            ->setParameter('status', LoanStatus::ACTIVE->value)
            ->getSingleScalarResult();
    }

    public function findForUpdate(int $id): ?MemberProfile
    {
        $this->assertActiveTransaction();
        $member = $this->getEntityManager()->find(MemberProfile::class, $id);

        if ($member !== null) {
            $this->getEntityManager()->refresh($member, LockMode::PESSIMISTIC_WRITE);
        }

        return $member;
    }
}
