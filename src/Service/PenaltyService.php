<?php

namespace App\Service;

use App\Entity\Loan;
use App\Entity\Penalty;
use App\Exception\PenaltyAlreadyAssessedException;
use App\Exception\PenaltyAmountOutOfRangeException;
use App\Repository\PenaltyRepository;
use Doctrine\ORM\EntityManagerInterface;

class PenaltyService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PenaltyRepository $penaltyRepository,
    ) {
    }

    public function assessForClosedLoan(Loan $loan): ?Penalty
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('A penalty must be assessed within the loan-closing transaction.');
        }

        $closedAt = $loan->getReturnedAt() ?? $loan->getLostAt();
        if ($loan->isActive() || $closedAt === null) {
            throw new \LogicException('A penalty can only be assessed for a closed loan.');
        }

        if ($loan->getPenalty() !== null || $this->penaltyRepository->findOneForLoan($loan) !== null) {
            throw new PenaltyAlreadyAssessedException('A penalty has already been assessed for this loan.');
        }

        $dueDay = $loan->getDueAt()->setTime(0, 0);
        $closedDay = $closedAt->setTime(0, 0);
        if ($closedDay <= $dueDay) {
            return null;
        }

        $lateDays = (int) $dueDay->diff($closedDay)->format('%a');
        $amountInMad = $lateDays * 2;
        if ($amountInMad > 999999) {
            throw new PenaltyAmountOutOfRangeException('The calculated penalty exceeds the DECIMAL(8, 2) range.');
        }

        $penalty = new Penalty($loan, sprintf('%d.00', $amountInMad), $closedAt);
        $this->entityManager->persist($penalty);

        return $penalty;
    }
}
