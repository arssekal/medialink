<?php

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Copy;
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

    /** @return list<Reservation> */
    public function findAllForMember(MemberProfile $memberProfile): array
    {
        return $this->createQueryBuilder('reservation')
            ->where('reservation.memberProfile = :member')
            ->setParameter('member', $memberProfile)
            ->orderBy('reservation.createdAt', 'DESC')
            ->addOrderBy('reservation.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findActiveForMemberAndEdition(MemberProfile $memberProfile, Edition $edition): ?Reservation
    {
        return $this->createQueryBuilder('reservation')
            ->where('reservation.memberProfile = :member')
            ->andWhere('reservation.edition = :edition')
            ->andWhere('reservation.status IN (:activeStatuses)')
            ->setParameter('member', $memberProfile)
            ->setParameter('edition', $edition)
            ->setParameter('activeStatuses', [
                ReservationStatus::WAITING->value,
                ReservationStatus::IN_TRANSIT->value,
                ReservationStatus::READY_FOR_PICKUP->value,
            ])
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<int> */
    public function findExpiredReadyIds(\DateTimeImmutable $at): array
    {
        $rows = $this->createQueryBuilder('reservation')
            ->select('reservation.id')
            ->where('reservation.status = :ready')
            ->andWhere('reservation.holdUntil <= :at')
            ->setParameter('ready', ReservationStatus::READY_FOR_PICKUP->value)
            ->setParameter('at', $at)
            ->orderBy('reservation.holdUntil', 'ASC')
            ->addOrderBy('reservation.id', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }

    public function findForUpdate(int $id): ?Reservation
    {
        $this->assertActiveTransaction();
        $reservation = $this->getEntityManager()->find(Reservation::class, $id);

        if ($reservation !== null) {
            $this->getEntityManager()->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
        }

        return $reservation;
    }

    public function findActiveAssignedToCopyForUpdate(Copy $copy): ?Reservation
    {
        $this->assertActiveTransaction();
        $reservation = $this->createQueryBuilder('reservation')
            ->where('reservation.assignedCopy = :copy')
            ->andWhere('reservation.status IN (:activeStatuses)')
            ->setParameter('copy', $copy)
            ->setParameter('activeStatuses', [
                ReservationStatus::IN_TRANSIT->value,
                ReservationStatus::READY_FOR_PICKUP->value,
            ])
            ->setMaxResults(1)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        if ($reservation !== null) {
            $this->getEntityManager()->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
        }

        return $reservation;
    }

    public function lockEditionForQueueOperation(Edition $edition): void
    {
        $this->assertActiveTransaction();
        $this->getEntityManager()->lock($edition, LockMode::PESSIMISTIC_WRITE);
    }

    public function findNextWaitingForEditionForUpdate(Edition $edition, Copy $copy): ?Reservation
    {
        $this->assertActiveTransaction();
        $this->getEntityManager()->lock($edition, LockMode::PESSIMISTIC_WRITE);
        $this->getEntityManager()->lock($copy, LockMode::PESSIMISTIC_WRITE);

        $reservation = $this->createQueueQuery($edition)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        if ($reservation !== null) {
            $this->getEntityManager()->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
        }

        return $reservation;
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
