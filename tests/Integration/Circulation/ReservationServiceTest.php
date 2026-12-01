<?php

namespace App\Tests\Integration\Circulation;

use App\Enum\ReservationStatus;
use App\Exception\ActiveReservationExistsException;
use App\Exception\ReservationNotExpiredException;
use App\Service\ReservationService;
use App\Service\TransferService;

final class ReservationServiceTest extends AbstractCirculationTestCase
{
    public function testReservationsAreAllocatedInFifoOrderWhenCopyReturns(): void
    {
        $scenario = $this->createScenario(memberCount: 3);
        $loans = static::getContainer()->get(\App\Service\LoanService::class);
        $service = static::getContainer()->get(ReservationService::class);
        $loan = $loans->borrow($scenario['copies'][0]->getId(), $scenario['members'][0]->getId());
        $first = $service->place($scenario['edition']->getId(), $scenario['members'][1]->getId(), $scenario['branch']->getId());
        $second = $service->place($scenario['edition']->getId(), $scenario['members'][2]->getId(), $scenario['branch']->getId());

        $loans->returnLoan($loan->getId());

        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $first->getStatus());
        self::assertSame(ReservationStatus::WAITING, $second->getStatus());
        self::assertSame($scenario['members'][1]->getId(), $first->getMemberProfile()->getId());
    }

    public function testDuplicateActiveReservationForSameMemberAndEditionIsRejected(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(ReservationService::class);
        $service->place($scenario['edition']->getId(), $scenario['members'][0]->getId(), $scenario['branch']->getId());

        $this->expectException(ActiveReservationExistsException::class);
        $service->place($scenario['edition']->getId(), $scenario['members'][0]->getId(), $scenario['branch']->getId());
    }

    public function testPickupHoldExpiresAfter48HoursAndServesNextWaitingMember(): void
    {
        $scenario = $this->createScenario(memberCount: 2);
        $service = static::getContainer()->get(ReservationService::class);
        $first = $service->place($scenario['edition']->getId(), $scenario['members'][0]->getId(), $scenario['branch']->getId());
        $second = $service->place($scenario['edition']->getId(), $scenario['members'][1]->getId(), $scenario['branch']->getId());
        $holdUntil = $first->getHoldUntil();

        self::assertNotNull($holdUntil);
        self::assertSame(
            $first->getReadyAt()?->modify('+48 hours')->format('Y-m-d H:i:s'),
            $holdUntil->format('Y-m-d H:i:s'),
        );
        self::assertSame(ReservationStatus::WAITING, $second->getStatus());

        $expired = $service->expire($first->getId(), $holdUntil);

        self::assertSame(ReservationStatus::EXPIRED, $expired->getStatus());
        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $second->getStatus());
        self::assertSame($scenario['copies'][0]->getId(), $second->getAssignedCopy()?->getId());
    }

    public function testReservationCannotExpireBeforeHoldWindowEnds(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(ReservationService::class);
        $reservation = $service->place($scenario['edition']->getId(), $scenario['members'][0]->getId(), $scenario['branch']->getId());

        $this->expectException(ReservationNotExpiredException::class);
        $service->expire($reservation->getId(), $reservation->getReadyAt());
    }

    public function testExpirationSweepExpiresDueReservations(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(ReservationService::class);
        $reservation = $service->place($scenario['edition']->getId(), $scenario['members'][0]->getId(), $scenario['branch']->getId());

        self::assertNotNull($reservation->getHoldUntil());
        self::assertSame(1, $service->expireDue($reservation->getHoldUntil()));
        self::assertSame(ReservationStatus::EXPIRED, $reservation->getStatus());
    }

    public function testCancellingInTransitReservationCancelsTransferAndServesNextMember(): void
    {
        $scenario = $this->createScenario(memberCount: 2);
        $service = static::getContainer()->get(ReservationService::class);
        $first = $service->place(
            $scenario['edition']->getId(),
            $scenario['members'][0]->getId(),
            $scenario['pickupBranch']->getId(),
        );
        $second = $service->place(
            $scenario['edition']->getId(),
            $scenario['members'][1]->getId(),
            $scenario['branch']->getId(),
        );

        $service->cancel($first->getId());

        self::assertSame(ReservationStatus::CANCELLED, $first->getStatus());
        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $second->getStatus());
        self::assertNull($first->getAssignedCopy());
        self::assertSame($scenario['copies'][0]->getId(), $second->getAssignedCopy()?->getId());
    }

    public function testCrossBranchReservationBecomesReadyOnlyOnTransferReceipt(): void
    {
        $scenario = $this->createScenario();
        $reservations = static::getContainer()->get(ReservationService::class);
        $transfers = static::getContainer()->get(TransferService::class);
        $reservation = $reservations->place(
            $scenario['edition']->getId(),
            $scenario['members'][0]->getId(),
            $scenario['pickupBranch']->getId(),
        );
        $transfer = $scenario['copies'][0]->getTransfers()->first();

        self::assertSame(ReservationStatus::IN_TRANSIT, $reservation->getStatus());
        self::assertNotFalse($transfer);
        self::assertSame($scenario['branch']->getId(), $scenario['copies'][0]->getBranch()->getId());

        $receivedAt = $transfer->getStartedAt()->modify('+3 hours');
        $transfers->receive($transfer->getId(), $receivedAt);

        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $reservation->getStatus());
        self::assertSame($scenario['pickupBranch']->getId(), $scenario['copies'][0]->getBranch()->getId());
        self::assertSame(
            $receivedAt->modify('+48 hours')->format('Y-m-d H:i:s'),
            $reservation->getHoldUntil()?->format('Y-m-d H:i:s'),
        );
    }
}
