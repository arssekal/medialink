<?php

namespace App\Tests\Integration\Circulation;

use App\Enum\CopyCondition;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Exception\CopyUnavailableException;
use App\Exception\InvalidClosureDateException;
use App\Exception\InvalidCopyStateException;
use App\Exception\LoanLimitExceededException;
use App\Exception\LoanNotActiveException;
use App\Exception\ReservationQueueNotEmptyException;
use App\Service\LoanService;
use App\Service\ReservationService;

final class LoanServiceTest extends AbstractCirculationTestCase
{
    public function testBorrowUsesSubscriptionDurationAndEnforcesConcurrentLoanLimit(): void
    {
        $scenario = $this->createScenario(copyCount: 2, maxActiveLoans: 1, loanDurationDays: 7);
        $service = static::getContainer()->get(LoanService::class);
        $borrowedAt = new \DateTimeImmutable('2026-06-01 10:00:00');
        $loan = $service->borrow($scenario['copies'][0]->getId(), $scenario['members'][0]->getId(), $borrowedAt);

        self::assertSame('2026-06-08 10:00:00', $loan->getDueAt()->format('Y-m-d H:i:s'));

        $this->expectException(LoanLimitExceededException::class);
        $service->borrow($scenario['copies'][1]->getId(), $scenario['members'][0]->getId(), $borrowedAt);
    }

    public function testCopyCannotHaveTwoActiveLoans(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(LoanService::class);
        $copyId = $scenario['copies'][0]->getId();
        $service->borrow($copyId, $scenario['members'][0]->getId());

        $this->expectException(CopyUnavailableException::class);
        $service->borrow($copyId, $scenario['members'][1]->getId());
    }

    public function testReturnAssessesTwoMadPerCalendarDayWithoutGracePeriod(): void
    {
        $scenario = $this->createScenario(loanDurationDays: 7);
        $service = static::getContainer()->get(LoanService::class);
        $loan = $service->borrow(
            $scenario['copies'][0]->getId(),
            $scenario['members'][0]->getId(),
            new \DateTimeImmutable('2026-06-01 10:00:00'),
        );

        $returned = $service->returnLoan($loan->getId(), new \DateTimeImmutable('2026-06-10 23:59:00'));

        self::assertSame(LoanStatus::RETURNED, $returned->getStatus());
        self::assertSame('4.00', $returned->getPenalty()?->getAmount());
        self::assertSame('2026-06-10 23:59:00', $returned->getPenalty()?->getAssessedAt()->format('Y-m-d H:i:s'));
    }

    public function testReturnOnDueCalendarDateDoesNotAssessPenalty(): void
    {
        $scenario = $this->createScenario(loanDurationDays: 7);
        $service = static::getContainer()->get(LoanService::class);
        $loan = $service->borrow(
            $scenario['copies'][0]->getId(),
            $scenario['members'][0]->getId(),
            new \DateTimeImmutable('2026-06-01 10:00:00'),
        );

        $returned = $service->returnLoan($loan->getId(), new \DateTimeImmutable('2026-06-08 23:59:00'));

        self::assertNull($returned->getPenalty());
    }

    public function testRenewalAddsPlanDurationWhenQueueIsEmpty(): void
    {
        $scenario = $this->createScenario(loanDurationDays: 7);
        $service = static::getContainer()->get(LoanService::class);
        $loan = $service->borrow(
            $scenario['copies'][0]->getId(),
            $scenario['members'][0]->getId(),
            new \DateTimeImmutable('2026-06-01 10:00:00'),
        );

        $renewed = $service->renew($loan->getId());

        self::assertSame('2026-06-15 10:00:00', $renewed->getDueAt()->format('Y-m-d H:i:s'));
        self::assertSame(1, $renewed->getRenewalCount());
    }

    public function testRenewalIsDeniedWhenAnyReservationIsWaiting(): void
    {
        $scenario = $this->createScenario();
        $loans = static::getContainer()->get(LoanService::class);
        $reservations = static::getContainer()->get(ReservationService::class);
        $loan = $loans->borrow($scenario['copies'][0]->getId(), $scenario['members'][0]->getId());
        $reservations->place(
            $scenario['edition']->getId(),
            $scenario['members'][1]->getId(),
            $scenario['branch']->getId(),
        );

        $this->expectException(ReservationQueueNotEmptyException::class);
        $loans->renew($loan->getId());
    }

    public function testReturnAllocatesCopyToFirstWaitingReservation(): void
    {
        $scenario = $this->createScenario(memberCount: 3);
        $loans = static::getContainer()->get(LoanService::class);
        $reservations = static::getContainer()->get(ReservationService::class);
        $loan = $loans->borrow(
            $scenario['copies'][0]->getId(),
            $scenario['members'][0]->getId(),
            new \DateTimeImmutable('2026-06-01 10:00:00'),
        );
        $first = $reservations->place(
            $scenario['edition']->getId(),
            $scenario['members'][1]->getId(),
            $scenario['branch']->getId(),
        );
        $second = $reservations->place(
            $scenario['edition']->getId(),
            $scenario['members'][2]->getId(),
            $scenario['branch']->getId(),
        );

        $loans->returnLoan($loan->getId(), new \DateTimeImmutable('2026-06-02 10:00:00'));

        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $first->getStatus());
        self::assertSame(ReservationStatus::WAITING, $second->getStatus());
        self::assertSame($scenario['copies'][0]->getId(), $first->getAssignedCopy()?->getId());
    }

    public function testReservedCopyCannotBeBorrowedByAnotherMember(): void
    {
        $scenario = $this->createScenario();
        $reservations = static::getContainer()->get(ReservationService::class);
        $loans = static::getContainer()->get(LoanService::class);
        $reservation = $reservations->place(
            $scenario['edition']->getId(),
            $scenario['members'][0]->getId(),
            $scenario['branch']->getId(),
        );

        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $reservation->getStatus());

        $this->expectException(CopyUnavailableException::class);
        $loans->borrow($scenario['copies'][0]->getId(), $scenario['members'][1]->getId());
    }

    public function testAssignedMemberCanBorrowReservedCopy(): void
    {
        $scenario = $this->createScenario();
        $reservations = static::getContainer()->get(ReservationService::class);
        $loans = static::getContainer()->get(LoanService::class);
        $reservation = $reservations->place(
            $scenario['edition']->getId(),
            $scenario['members'][0]->getId(),
            $scenario['branch']->getId(),
        );

        $loan = $loans->borrow($scenario['copies'][0]->getId(), $scenario['members'][0]->getId());

        self::assertSame(ReservationStatus::FULFILLED, $reservation->getStatus());
        self::assertSame($scenario['members'][0]->getId(), $loan->getMemberProfile()->getId());
    }

    public function testDamagedCopyCannotBeBorrowedUntilRestored(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(LoanService::class);
        $copyId = $scenario['copies'][0]->getId();
        $service->markCopyDamaged($copyId);

        try {
            $service->borrow($copyId, $scenario['members'][0]->getId());
            self::fail('A damaged copy must not be borrowable.');
        } catch (CopyUnavailableException) {
            self::assertSame(CopyCondition::DAMAGED, $scenario['copies'][0]->getCondition());
        }
    }

    public function testRestoringDamagedCopyMakesItAvailableAgain(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(LoanService::class);
        $copyId = $scenario['copies'][0]->getId();
        $service->markCopyDamaged($copyId);

        $copy = $service->restoreCopy($copyId);
        $loan = $service->borrow($copyId, $scenario['members'][0]->getId());

        self::assertSame(CopyCondition::GOOD, $copy->getCondition());
        self::assertSame(LoanStatus::ACTIVE, $loan->getStatus());
    }

    public function testDeclaringCopyLostClosesLoanAndAssessesOverduePenalty(): void
    {
        $scenario = $this->createScenario(loanDurationDays: 7);
        $service = static::getContainer()->get(LoanService::class);
        $loan = $service->borrow(
            $scenario['copies'][0]->getId(),
            $scenario['members'][0]->getId(),
            new \DateTimeImmutable('2026-06-01 10:00:00'),
        );

        $copy = $service->declareLost($scenario['copies'][0]->getId(), new \DateTimeImmutable('2026-06-10 10:00:00'));

        self::assertSame(CopyCondition::LOST, $copy->getCondition());
        self::assertSame(LoanStatus::LOST, $loan->getStatus());
        self::assertSame('4.00', $loan->getPenalty()?->getAmount());
        self::assertNotNull($loan->getLostAt());
    }

    public function testClosedLoanCannotBeReturnedAgain(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(LoanService::class);
        $loan = $service->borrow($scenario['copies'][0]->getId(), $scenario['members'][0]->getId());
        $service->returnLoan($loan->getId());

        $this->expectException(LoanNotActiveException::class);
        $service->returnLoan($loan->getId());
    }

    public function testClosureBeforeBorrowingIsRejected(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(LoanService::class);
        $loan = $service->borrow(
            $scenario['copies'][0]->getId(),
            $scenario['members'][0]->getId(),
            new \DateTimeImmutable('2026-06-02 10:00:00'),
        );

        $this->expectException(InvalidClosureDateException::class);
        $service->returnLoan($loan->getId(), new \DateTimeImmutable('2026-06-01 10:00:00'));
    }

    public function testLostCopyCannotBeMarkedDamaged(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(LoanService::class);
        $copyId = $scenario['copies'][0]->getId();
        $service->declareLost($copyId);

        $this->expectException(InvalidCopyStateException::class);
        $service->markCopyDamaged($copyId);
    }
}
