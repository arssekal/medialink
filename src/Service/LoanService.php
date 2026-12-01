<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Loan;
use App\Entity\MemberProfile;
use App\Entity\Reservation;
use App\Enum\CopyCondition;
use App\Enum\ReservationStatus;
use App\Exception\CopyUnavailableException;
use App\Exception\EntityNotFoundException;
use App\Exception\InactiveMemberException;
use App\Exception\InvalidClosureDateException;
use App\Exception\InvalidCopyStateException;
use App\Exception\LoanLimitExceededException;
use App\Exception\LoanNotActiveException;
use App\Exception\ReservationQueueNotEmptyException;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\LoanRepository;
use App\Repository\MemberProfileRepository;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use Doctrine\ORM\EntityManagerInterface;

class LoanService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EditionRepository $editionRepository,
        private readonly MemberProfileRepository $memberProfileRepository,
        private readonly CopyRepository $copyRepository,
        private readonly LoanRepository $loanRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly TransferRepository $transferRepository,
        private readonly ReservationService $reservationService,
        private readonly PenaltyService $penaltyService,
    ) {
    }

    public function borrow(int $copyId, int $memberProfileId, ?\DateTimeImmutable $borrowedAt = null): Loan
    {
        $borrowedAt ??= new \DateTimeImmutable();
        $copySnapshot = $this->copyRepository->find($copyId)
            ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

        return $this->entityManager->wrapInTransaction(function () use ($copyId, $memberProfileId, $borrowedAt, $copySnapshot): Loan {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The copy edition was not found.');
            $member = $this->memberProfileRepository->findForUpdate($memberProfileId)
                ?? throw new EntityNotFoundException(sprintf('Member profile %d was not found.', $memberProfileId));
            $copy = $this->copyRepository->findForUpdate($copyId)
                ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

            $this->assertMemberActive($member);
            if ($copy->getCondition() !== CopyCondition::GOOD) {
                throw new CopyUnavailableException('Only a copy in good condition can be borrowed.');
            }

            $assignedReservation = $this->reservationRepository->findActiveAssignedToCopyForUpdate($copy);
            $this->synchronizeAssignedReservation($copy, $assignedReservation);
            if ($assignedReservation !== null) {
                $reservation = $assignedReservation;
                if ($reservation->getStatus() !== ReservationStatus::READY_FOR_PICKUP
                    || $reservation->getMemberProfile()->getId() !== $member->getId()
                    || $reservation->getHoldUntil() === null
                    || $reservation->getHoldUntil() <= $borrowedAt) {
                    throw new CopyUnavailableException('This copy is reserved for another member or is not ready for pickup.');
                }

                $reservation->fulfill();
            } elseif ($this->reservationRepository->hasWaitingForEdition($copy->getEdition())) {
                throw new ReservationQueueNotEmptyException('A waiting reservation has priority over an unassigned copy.');
            }

            if ($this->loanRepository->findActiveForCopy($copy) !== null
                || $this->transferRepository->findActiveForCopy($copy) !== null) {
                throw new CopyUnavailableException('The copy is already in circulation.');
            }

            $plan = $member->getSubscriptionPlan();
            if ($this->memberProfileRepository->countActiveLoans($member) >= $plan->getMaxActiveLoans()) {
                throw new LoanLimitExceededException('The member has reached the active-loan limit for this plan.');
            }

            $dueAt = $borrowedAt->modify(sprintf('+%d days', $plan->getLoanDurationDays()));
            $loan = new Loan($copy, $member, $borrowedAt, $dueAt);
            $this->entityManager->persist($loan);
            $this->entityManager->flush();

            return $loan;
        });
    }

    public function returnLoan(int $loanId, ?\DateTimeImmutable $returnedAt = null): Loan
    {
        $returnedAt ??= new \DateTimeImmutable();
        $snapshot = $this->loanRepository->find($loanId)
            ?? throw new EntityNotFoundException(sprintf('Loan %d was not found.', $loanId));
        $copySnapshot = $snapshot->getCopy();

        return $this->entityManager->wrapInTransaction(function () use ($loanId, $returnedAt, $snapshot, $copySnapshot): Loan {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The loan edition was not found.');
            $this->entityManager->refresh($snapshot);
            $this->memberProfileRepository->findForUpdate($snapshot->getMemberProfile()->getId())
                ?? throw new EntityNotFoundException('The loan member profile was not found.');
            $copy = $this->copyRepository->findForUpdate($copySnapshot->getId())
                ?? throw new EntityNotFoundException('The loan copy was not found.');
            $loan = $this->loanRepository->findForUpdate($loanId)
                ?? throw new EntityNotFoundException(sprintf('Loan %d was not found.', $loanId));

            if (!$loan->isActive()) {
                throw new LoanNotActiveException('Only an active loan can be returned.');
            }
            if ($returnedAt < $loan->getBorrowedAt()) {
                throw new InvalidClosureDateException('A loan cannot be returned before it was borrowed.');
            }

            $loan->return($returnedAt);
            $this->penaltyService->assessForClosedLoan($loan);
            $this->entityManager->flush();
            $this->reservationService->assignWaitingReservationToCopyWithinTransaction($copy, $returnedAt);

            return $loan;
        });
    }

    public function renew(int $loanId): Loan
    {
        $snapshot = $this->loanRepository->find($loanId)
            ?? throw new EntityNotFoundException(sprintf('Loan %d was not found.', $loanId));
        $copySnapshot = $snapshot->getCopy();

        return $this->entityManager->wrapInTransaction(function () use ($loanId, $snapshot, $copySnapshot): Loan {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The loan edition was not found.');
            $this->entityManager->refresh($snapshot);
            $member = $this->memberProfileRepository->findForUpdate($snapshot->getMemberProfile()->getId())
                ?? throw new EntityNotFoundException('The loan member profile was not found.');
            $this->copyRepository->findForUpdate($copySnapshot->getId())
                ?? throw new EntityNotFoundException('The loan copy was not found.');
            $loan = $this->loanRepository->findForUpdate($loanId)
                ?? throw new EntityNotFoundException(sprintf('Loan %d was not found.', $loanId));

            if (!$loan->isActive()) {
                throw new LoanNotActiveException('Only an active loan can be renewed.');
            }
            if ($this->reservationRepository->hasWaitingForEdition($copySnapshot->getEdition())) {
                throw new ReservationQueueNotEmptyException('A loan cannot be renewed while reservations are waiting for its edition.');
            }

            $newDueAt = $loan->getDueAt()->modify(sprintf('+%d days', $member->getSubscriptionPlan()->getLoanDurationDays()));
            $loan->setDueAt($newDueAt);
            $this->entityManager->flush();

            return $loan;
        });
    }

    public function markCopyDamaged(int $copyId): Copy
    {
        $copySnapshot = $this->copyRepository->find($copyId)
            ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

        return $this->entityManager->wrapInTransaction(function () use ($copyId, $copySnapshot): Copy {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The copy edition was not found.');
            $copy = $this->copyRepository->findForUpdate($copyId)
                ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

            if ($copy->getCondition() === CopyCondition::LOST) {
                throw new InvalidCopyStateException('A lost copy cannot be marked damaged.');
            }

            $this->lockAssignedCirculation($copy);
            $copy->markDamaged();
            $this->entityManager->flush();

            return $copy;
        });
    }

    public function restoreCopy(int $copyId): Copy
    {
        $copySnapshot = $this->copyRepository->find($copyId)
            ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

        return $this->entityManager->wrapInTransaction(function () use ($copyId, $copySnapshot): Copy {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The copy edition was not found.');
            $copy = $this->copyRepository->findForUpdate($copyId)
                ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

            if ($copy->getCondition() !== CopyCondition::DAMAGED) {
                throw new InvalidCopyStateException('Only a damaged copy can be restored.');
            }

            $copy->restore();
            $this->entityManager->flush();
            $this->reservationService->assignWaitingReservationToCopyWithinTransaction($copy, new \DateTimeImmutable());

            return $copy;
        });
    }

    public function declareLost(int $copyId, ?\DateTimeImmutable $lostAt = null, ?int $expectedActiveLoanId = null): Copy
    {
        $lostAt ??= new \DateTimeImmutable();
        $copySnapshot = $this->copyRepository->find($copyId)
            ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

        return $this->entityManager->wrapInTransaction(function () use ($copyId, $lostAt, $copySnapshot, $expectedActiveLoanId): Copy {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The copy edition was not found.');
            $activeLoanSnapshot = $this->loanRepository->findActiveForCopy($copySnapshot);
            if ($activeLoanSnapshot !== null) {
                $this->entityManager->refresh($activeLoanSnapshot);
                $this->memberProfileRepository->findForUpdate($activeLoanSnapshot->getMemberProfile()->getId())
                    ?? throw new EntityNotFoundException('The loan member profile was not found.');
            }
            $copy = $this->copyRepository->findForUpdate($copyId)
                ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));
            if ($copy->getCondition() === CopyCondition::LOST) {
                throw new InvalidCopyStateException('The copy is already marked lost.');
            }

            $loan = $this->loanRepository->findActiveForCopyForUpdate($copy);
            if ($expectedActiveLoanId !== null && $loan?->getId() !== $expectedActiveLoanId) {
                throw new LoanNotActiveException('The selected loan is no longer active for this copy.');
            }
            if ($loan !== null && $lostAt < $loan->getBorrowedAt()) {
                throw new InvalidClosureDateException('A copy cannot be declared lost before its active loan starts.');
            }
            $this->lockAssignedCirculation($copy);

            $loan?->declareLost($lostAt);
            $copy->markLost($lostAt);
            if ($loan !== null) {
                $this->penaltyService->assessForClosedLoan($loan);
            }
            $this->entityManager->flush();

            return $copy;
        });
    }

    private function lockAssignedCirculation(Copy $copy): void
    {
        $transfer = $this->transferRepository->findActiveForCopyForUpdate($copy);
        if ($transfer !== null) {
            $copy->addTransfer($transfer);
        }

        $reservation = $this->reservationRepository->findActiveAssignedToCopyForUpdate($copy);
        $this->synchronizeAssignedReservation($copy, $reservation);
    }

    private function synchronizeAssignedReservation(Copy $copy, ?Reservation $reservation): void
    {
        $current = $copy->getAssignedReservation();
        if ($current !== null && ($reservation === null || $current->getId() !== $reservation->getId())) {
            $copy->removeAssignedReservation($current);
        }

        if ($reservation !== null) {
            $copy->addAssignedReservation($reservation);
        }
    }

    private function assertMemberActive(MemberProfile $member): void
    {
        if (!$member->getAccount()->isActive()) {
            throw new InactiveMemberException('An inactive account cannot borrow a copy.');
        }
    }
}
