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

        return $this->getEntityManager()->find(Transfer::class, $id, LockMode::PESSIMISTIC_WRITE);
    }
}
