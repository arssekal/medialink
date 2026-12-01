<?php

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\CopyCondition;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\EntityNotFoundException;
use App\Exception\ReservationQueueNotEmptyException;
use App\Exception\TransferNotAllowedException;
use App\Repository\BranchRepository;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Repository\TransferRepository;
use Doctrine\ORM\EntityManagerInterface;

class TransferService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EditionRepository $editionRepository,
        private readonly CopyRepository $copyRepository,
        private readonly BranchRepository $branchRepository,
        private readonly LoanRepository $loanRepository,
        private readonly ReservationRepository $reservationRepository,
        private readonly TransferRepository $transferRepository,
        private readonly ReservationService $reservationService,
    ) {
    }

    public function start(int $copyId, int $destinationBranchId, ?\DateTimeImmutable $startedAt = null): Transfer
    {
        $startedAt ??= new \DateTimeImmutable();
        $copySnapshot = $this->copyRepository->find($copyId)
            ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));

        return $this->entityManager->wrapInTransaction(function () use ($copyId, $destinationBranchId, $startedAt, $copySnapshot): Transfer {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The copy edition was not found.');
            $copy = $this->copyRepository->findForUpdate($copyId)
                ?? throw new EntityNotFoundException(sprintf('Copy %d was not found.', $copyId));
            $destination = $this->branchRepository->find($destinationBranchId)
                ?? throw new EntityNotFoundException(sprintf('Branch %d was not found.', $destinationBranchId));

            if ($copy->getBranch()->getId() === $destination->getId()) {
                throw new TransferNotAllowedException('The destination branch must differ from the current branch.');
            }
            $activeLoan = $this->loanRepository->findActiveForCopy($copy);
            $activeTransfer = $this->transferRepository->findActiveForCopyForUpdate($copy);
            if ($activeTransfer !== null) {
                $copy->addTransfer($activeTransfer);
            }
            $assignedReservation = $this->reservationRepository->findActiveAssignedToCopyForUpdate($copy);
            $this->synchronizeAssignedReservation($copy, $assignedReservation);

            if ($copy->getCondition() !== CopyCondition::GOOD
                || $activeLoan !== null
                || $activeTransfer !== null
                || $assignedReservation !== null) {
                throw new TransferNotAllowedException('Only an available copy can be transferred.');
            }
            if ($this->reservationRepository->hasWaitingForEdition($copy->getEdition())) {
                throw new ReservationQueueNotEmptyException('A waiting reservation must be served before a manual transfer.');
            }

            $transfer = new Transfer($copy, $copy->getBranch(), $destination, $startedAt);
            $this->entityManager->persist($transfer);
            $this->entityManager->flush();

            return $transfer;
        });
    }

    public function receive(int $transferId, ?\DateTimeImmutable $receivedAt = null): Transfer
    {
        $receivedAt ??= new \DateTimeImmutable();
        $snapshot = $this->transferRepository->find($transferId)
            ?? throw new EntityNotFoundException(sprintf('Transfer %d was not found.', $transferId));
        $copySnapshot = $snapshot->getCopy();

        return $this->entityManager->wrapInTransaction(function () use ($transferId, $receivedAt, $snapshot, $copySnapshot): Transfer {
            $this->editionRepository->findForUpdate($copySnapshot->getEdition()->getId())
                ?? throw new EntityNotFoundException('The transfer edition was not found.');
            $this->entityManager->refresh($snapshot);
            $copy = $this->copyRepository->findForUpdate($copySnapshot->getId())
                ?? throw new EntityNotFoundException('The transfer copy was not found.');
            $transfer = $this->transferRepository->findForUpdate($transferId)
                ?? throw new EntityNotFoundException(sprintf('Transfer %d was not found.', $transferId));

            if ($transfer->getStatus() !== TransferStatus::IN_TRANSIT || $receivedAt < $transfer->getStartedAt()) {
                throw new TransferNotAllowedException('Only an active transfer can be received after it starts.');
            }

            $reservation = $this->reservationRepository->findActiveAssignedToCopyForUpdate($copy);
            $this->synchronizeAssignedReservation($copy, $reservation);
            $transfer->receive($receivedAt);
            if ($reservation !== null) {
                if ($reservation->getStatus() !== ReservationStatus::IN_TRANSIT
                    || $reservation->getAssignedCopy()?->getId() !== $copy->getId()
                    || $reservation->getPickupBranch()->getId() !== $transfer->getDestinationBranch()->getId()) {
                    throw new TransferNotAllowedException('The transfer does not match the assigned reservation.');
                }

                $reservation->markReadyForPickup($receivedAt);
                $this->entityManager->flush();
            } else {
                $this->entityManager->flush();
                $this->reservationService->assignWaitingReservationToCopyWithinTransaction($copy, $receivedAt);
            }

            return $transfer;
        });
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
}
