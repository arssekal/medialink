<?php

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Enum\CopyCondition;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Copy> */
class CopyRepository extends ServiceEntityRepository
{
    use RequiresActiveTransaction;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /** @return list<Copy> */
    public function findAvailableForEdition(Edition $edition): array
    {
        $editionId = $edition->getId();
        if ($editionId === null) {
            return [];
        }

        return $this->findAvailableForEditions([$editionId]);
    }

    /**
     * @param list<int> $editionIds
     *
     * @return list<Copy>
     */
    public function findAvailableForEditions(array $editionIds, ?int $branchId = null): array
    {
        if ($editionIds === []) {
            return [];
        }

        $queryBuilder = $this->createQueryBuilder('copy')
            ->where('copy.edition IN (:editionIds)')
            ->andWhere('copy.condition = :good')
            ->andWhere('NOT EXISTS (
                SELECT loan.id FROM App\Entity\Loan loan
                WHERE loan.copy = copy AND loan.status = :activeLoan
            )')
            ->andWhere('NOT EXISTS (
                SELECT reservation.id FROM App\Entity\Reservation reservation
                WHERE reservation.assignedCopy = copy
                  AND reservation.status IN (:activeReservations)
            )')
            ->andWhere('NOT EXISTS (
                SELECT transfer.id FROM App\Entity\Transfer transfer
                WHERE transfer.copy = copy AND transfer.status = :activeTransfer
            )')
            ->setParameter('editionIds', $editionIds)
            ->setParameter('good', CopyCondition::GOOD->value)
            ->setParameter('activeLoan', LoanStatus::ACTIVE->value)
            ->setParameter('activeReservations', [
                ReservationStatus::IN_TRANSIT->value,
                ReservationStatus::READY_FOR_PICKUP->value,
            ])
            ->setParameter('activeTransfer', TransferStatus::IN_TRANSIT->value);

        if ($branchId !== null) {
            $queryBuilder->join('copy.branch', 'branch')
                ->andWhere('branch.id = :branchId')
                ->setParameter('branchId', $branchId);
        }

        return $queryBuilder
            ->orderBy('copy.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findForUpdate(int $id): ?Copy
    {
        $this->assertActiveTransaction();
        $copy = $this->getEntityManager()->find(Copy::class, $id);

        if ($copy !== null) {
            $this->getEntityManager()->refresh($copy, LockMode::PESSIMISTIC_WRITE);
        }

        return $copy;
    }
}
