<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Transfer;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Transfer> */
class TransferRepository extends ServiceEntityRepository
{
    use RequiresActiveTransaction;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transfer::class);
    }

    public function findActiveForCopy(Copy $copy): ?Transfer
    {
        return $this->findOneBy(['copy' => $copy, 'status' => TransferStatus::IN_TRANSIT]);
    }

    public function findForUpdate(int $id): ?Transfer
    {
        $this->assertActiveTransaction();
        $transfer = $this->getEntityManager()->find(Transfer::class, $id);

        if ($transfer !== null) {
            $this->getEntityManager()->refresh($transfer, LockMode::PESSIMISTIC_WRITE);
        }

        return $transfer;
    }

    public function findActiveForCopyForUpdate(Copy $copy): ?Transfer
    {
        $this->assertActiveTransaction();
        $transfer = $this->createQueryBuilder('transfer')
            ->where('transfer.copy = :copy')
            ->andWhere('transfer.status = :active')
            ->setParameter('copy', $copy)
            ->setParameter('active', TransferStatus::IN_TRANSIT->value)
            ->setMaxResults(1)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        if ($transfer !== null) {
            $this->getEntityManager()->refresh($transfer, LockMode::PESSIMISTIC_WRITE);
        }

        return $transfer;
    }
}
