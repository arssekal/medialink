<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\MemberProfile;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\CopyCondition;
use App\Enum\ReservationStatus;
use App\Exception\ActiveReservationExistsException;
use App\Exception\EntityNotFoundException;
use App\Exception\InactiveMemberException;
use App\Exception\ReservationNotActiveException;
use App\Exception\ReservationNotExpiredException;
use App\Repository\BranchRepository;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\MemberProfileRepository;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use Doctrine\ORM\EntityManagerInterface;

class ReservationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EditionRepository $editionRepository,
        private readonly MemberProfileRepository $memberProfileRepository,
        private readonly BranchRepository $branchRepository,
        private readonly CopyRepository $copyRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly TransferRepository $transferRepository,
    ) {
    }

    public function place(int $editionId, int $memberProfileId, int $pickupBranchId): Reservation
    {
        return $this->entityManager->wrapInTransaction(function () use ($editionId, $memberProfileId, $pickupBranchId): Reservation {
            $edition = $this->editionRepository->findForUpdate($editionId)
                ?? throw new EntityNotFoundException(sprintf('Edition %d was not found.', $editionId));
            $member = $this->memberProfileRepository->findForUpdate($memberProfileId)
                ?? throw new EntityNotFoundException(sprintf('Member profile %d was not found.', $memberProfileId));
            $pickupBranch = $this->branchRepository->find($pickupBranchId)
                ?? throw new EntityNotFoundException(sprintf('Branch %d was not found.', $pickupBranchId));

            $this->assertMemberActive($member);
            if ($this->reservationRepository->findActiveForMemberAndEdition($member, $edition) !== null) {
                throw new ActiveReservationExistsException('The member already has an active reservation for this edition.');
            }

            $now = new \DateTimeImmutable();
            $reservation = new Reservation($edition, $member, $pickupBranch, $now);
            $this->entityManager->persist($reservation);
            $this->entityManager->flush();

            $this->allocateAvailableCopiesWithinTransaction($edition, $now);

            return $reservation;
        });
    }

    public function cancel(int $reservationId): Reservation
    {
        $snapshot = $this->reservationRepository->find($reservationId)
            ?? throw new EntityNotFoundException(sprintf('Reservation %d was not found.', $reservationId));

        return $this->entityManager->wrapInTransaction(function () use ($reservationId, $snapshot): Reservation {
            $this->editionRepository->findForUpdate($snapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The reservation edition was not found.');
            $this->entityManager->refresh($snapshot);
            $copyId = $snapshot->getAssignedCopy()?->getId();
            $copy = $copyId === null ? null : $this->copyRepository->findForUpdate($copyId);
            if ($copyId !== null && $copy === null) {
                throw new EntityNotFoundException('The assigned copy was not found.');
            }

            $transfer = null;
            if ($copy !== null && $snapshot->getStatus() === ReservationStatus::IN_TRANSIT) {
                $transfer = $this->transferRepository->findActiveForCopyForUpdate($copy);
                if ($transfer !== null) {
                    $copy->addTransfer($transfer);
                    $transfer->cancel();
                }
            }

            $reservation = $this->reservationRepository->findForUpdate($reservationId)
                ?? throw new EntityNotFoundException(sprintf('Reservation %d was not found.', $reservationId));
            if (!in_array($reservation->getStatus(), [
                ReservationStatus::WAITING,
                ReservationStatus::IN_TRANSIT,
                ReservationStatus::READY_FOR_PICKUP,
            ], true)) {
                throw new ReservationNotActiveException('Only an active reservation can be cancelled.');
            }

            if ($copy !== null && $reservation->getAssignedCopy() !== null) {
                $copy->addAssignedReservation($reservation);
            }

            $reservation->cancel();
            $this->entityManager->flush();

            if ($copy !== null) {
                $this->assignWaitingReservationToCopyWithinTransaction($copy, new \DateTimeImmutable());
            }

            return $reservation;
        });
    }

    public function expire(int $reservationId, ?\DateTimeImmutable $expiredAt = null): Reservation
    {
        $expiredAt ??= new \DateTimeImmutable();
        $snapshot = $this->reservationRepository->find($reservationId)
            ?? throw new EntityNotFoundException(sprintf('Reservation %d was not found.', $reservationId));

        return $this->entityManager->wrapInTransaction(function () use ($reservationId, $expiredAt, $snapshot): Reservation {
            $this->editionRepository->findForUpdate($snapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The reservation edition was not found.');
            $this->entityManager->refresh($snapshot);
            $copyId = $snapshot->getAssignedCopy()?->getId();
            $copy = $copyId === null ? null : $this->copyRepository->findForUpdate($copyId);
            if ($copyId !== null && $copy === null) {
                throw new EntityNotFoundException('The assigned copy was not found.');
            }

            $reservation = $this->reservationRepository->findForUpdate($reservationId)
                ?? throw new EntityNotFoundException(sprintf('Reservation %d was not found.', $reservationId));
            if ($reservation->getStatus() !== ReservationStatus::READY_FOR_PICKUP
                || $reservation->getHoldUntil() === null
                || $expiredAt < $reservation->getHoldUntil()) {
                throw new ReservationNotExpiredException('The reservation pickup window has not expired.');
            }

            if ($copy !== null && $reservation->getAssignedCopy() !== null) {
                $copy->addAssignedReservation($reservation);
            }
            $reservation->expire($expiredAt);
            $this->entityManager->flush();

            if ($copy !== null) {
                $this->assignWaitingReservationToCopyWithinTransaction($copy, $expiredAt);
            }

            return $reservation;
        });
    }

    public function expireDue(?\DateTimeImmutable $at = null): int
    {
        $at ??= new \DateTimeImmutable();
        $ids = $this->reservationRepository->findExpiredReadyIds($at);
        $expiredCount = 0;

        foreach ($ids as $id) {
            if ($this->expireIfDue($id, $at)) {
                ++$expiredCount;
            }
        }

        return $expiredCount;
    }

    private function allocateAvailableCopiesWithinTransaction(Edition $edition, \DateTimeImmutable $at): int
    {
        $this->assertActiveTransaction();
        $this->reservationRepository->lockEditionForQueueOperation($edition);
        $allocated = 0;

        foreach ($this->copyRepository->findAvailableForEdition($edition) as $candidate) {
            $copy = $this->copyRepository->findForUpdate($candidate->getId());
            if ($copy === null) {
                continue;
            }

            if (!$this->assignWaitingReservationToCopyWithinTransaction($copy, $at)) {
                break;
            }

            ++$allocated;
        }

        return $allocated;
    }

    public function assignWaitingReservationToCopyWithinTransaction(Copy $copy, \DateTimeImmutable $at): bool
    {
        $this->assertActiveTransaction();
        if ($copy->getCondition() !== CopyCondition::GOOD) {
            return false;
        }

        $availableCopies = $this->copyRepository->findAvailableForEdition($copy->getEdition());
        $copyIsAvailable = false;
        foreach ($availableCopies as $availableCopy) {
            if ($availableCopy->getId() === $copy->getId()) {
                $copyIsAvailable = true;
                break;
            }
        }
        if (!$copyIsAvailable) {
            return false;
        }

        $next = $this->reservationRepository->findNextWaitingForEditionForUpdate($copy->getEdition(), $copy);
        if ($next === null) {
            return false;
        }

        $next->assignToCopy($copy, $at);
        if ($next->getStatus() === ReservationStatus::IN_TRANSIT) {
            $transfer = new Transfer($copy, $copy->getBranch(), $next->getPickupBranch(), $at);
            $this->entityManager->persist($transfer);
        }
        $this->entityManager->flush();

        return true;
    }

    private function expireIfDue(int $reservationId, \DateTimeImmutable $at): bool
    {
        $snapshot = $this->reservationRepository->find($reservationId);
        if ($snapshot === null
            || $snapshot->getStatus() !== ReservationStatus::READY_FOR_PICKUP
            || $snapshot->getHoldUntil() === null
            || $at < $snapshot->getHoldUntil()) {
            return false;
        }

        return $this->entityManager->wrapInTransaction(function () use ($reservationId, $at, $snapshot): bool {
            $edition = $this->editionRepository->findForUpdate($snapshot->getEdition()->getId());
            if ($edition === null) {
                throw new EntityNotFoundException('The reservation edition was not found.');
            }
            $this->entityManager->refresh($snapshot);
            if ($snapshot->getStatus() !== ReservationStatus::READY_FOR_PICKUP
                || $snapshot->getHoldUntil() === null
                || $at < $snapshot->getHoldUntil()) {
                return false;
            }
            $copyId = $snapshot->getAssignedCopy()?->getId();
            $copy = $copyId === null ? null : $this->copyRepository->findForUpdate($copyId);
            if ($copyId !== null && $copy === null) {
                throw new EntityNotFoundException('The assigned copy was not found.');
            }

            $reservation = $this->reservationRepository->findForUpdate($reservationId);
            if ($reservation === null
                || $reservation->getStatus() !== ReservationStatus::READY_FOR_PICKUP
                || $reservation->getHoldUntil() === null
                || $at < $reservation->getHoldUntil()) {
                return false;
            }

            if ($copy !== null && $reservation->getAssignedCopy() !== null) {
                $copy->addAssignedReservation($reservation);
            }
            $reservation->expire($at);
            $this->entityManager->flush();
            if ($copy !== null) {
                $this->assignWaitingReservationToCopyWithinTransaction($copy, $at);
            }

            return true;
        });
    }

    private function assertMemberActive(MemberProfile $member): void
    {
        if (!$member->getAccount()->isActive()) {
            throw new InactiveMemberException('An inactive account cannot place a reservation.');
        }
    }

    private function assertActiveTransaction(): void
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('Reservation allocation requires an active transaction.');
        }
    }
}
