<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Copy;
use App\Entity\Branch;
use App\Entity\MemberProfile;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Reservation> */
class ReservationRepository extends ServiceEntityRepository
{
    use RequiresActiveTransaction;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    public function findNextWaitingForEdition(Edition $edition): ?Reservation
    {
        return $this->createQueueQuery($edition)->getQuery()->getOneOrNullResult();
    }

    public function lockEditionForQueueOperation(Edition $edition): void
    {
        $this->assertActiveTransaction();
        $this->getEntityManager()->lock($edition, LockMode::PESSIMISTIC_WRITE);
    }

    public function createWaitingReservation(
        Edition $edition,
        MemberProfile $memberProfile,
        Branch $pickupBranch,
    ): Reservation {
        $this->lockEditionForQueueOperation($edition);
        $reservation = new Reservation($edition, $memberProfile, $pickupBranch);
        $this->getEntityManager()->persist($reservation);

        return $reservation;
    }

    public function findNextWaitingForEditionForUpdate(Edition $edition, Copy $copy): ?Reservation
    {
        $this->assertActiveTransaction();
        $this->getEntityManager()->lock($edition, LockMode::PESSIMISTIC_WRITE);
        $this->getEntityManager()->lock($copy, LockMode::PESSIMISTIC_WRITE);

        return $this->createQueueQuery($edition)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function hasWaitingForEdition(Edition $edition): bool
    {
        return $this->createQueryBuilder('reservation')
            ->select('1')
            ->where('reservation.edition = :edition')
            ->andWhere('reservation.status = :waiting')
            ->setParameter('edition', $edition)
            ->setParameter('waiting', ReservationStatus::WAITING->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    private function createQueueQuery(Edition $edition): \Doctrine\ORM\QueryBuilder
    {
        return $this->createQueryBuilder('reservation')
            ->where('reservation.edition = :edition')
            ->andWhere('reservation.status = :waiting')
            ->setParameter('edition', $edition)
            ->setParameter('waiting', ReservationStatus::WAITING->value)
            ->orderBy('reservation.createdAt', 'ASC')
            ->addOrderBy('reservation.id', 'ASC')
            ->setMaxResults(1);
    }
}
