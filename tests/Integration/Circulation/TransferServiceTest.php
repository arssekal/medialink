<?php

namespace App\Tests\Integration\Circulation;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\ReservationQueueNotEmptyException;
use App\Exception\TransferNotAllowedException;
use App\Service\ReservationService;
use App\Service\TransferService;

final class TransferServiceTest extends AbstractCirculationTestCase
{
    public function testCopyLocationChangesOnlyWhenTransferIsReceived(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(TransferService::class);
        $copy = $scenario['copies'][0];
        $transfer = $service->start($copy->getId(), $scenario['pickupBranch']->getId());

        self::assertSame(TransferStatus::IN_TRANSIT, $transfer->getStatus());
        self::assertSame($scenario['branch']->getId(), $copy->getBranch()->getId());

        $receivedAt = $transfer->getStartedAt()->modify('+1 day');
        $service->receive($transfer->getId(), $receivedAt);

        self::assertSame(TransferStatus::RECEIVED, $transfer->getStatus());
        self::assertSame($scenario['pickupBranch']->getId(), $copy->getBranch()->getId());
        self::assertSame($receivedAt, $transfer->getReceivedAt());
    }

    public function testTransferReceiptAllocatesAReservationCreatedDuringTransit(): void
    {
        $scenario = $this->createScenario();
        $transfers = static::getContainer()->get(TransferService::class);
        $reservations = static::getContainer()->get(ReservationService::class);
        $transfer = $transfers->start(
            $scenario['copies'][0]->getId(),
            $scenario['pickupBranch']->getId(),
        );
        $reservation = $reservations->place(
            $scenario['edition']->getId(),
            $scenario['members'][0]->getId(),
            $scenario['pickupBranch']->getId(),
        );

        self::assertSame(ReservationStatus::WAITING, $reservation->getStatus());

        $transfers->receive($transfer->getId(), $transfer->getStartedAt()->modify('+1 hour'));

        self::assertSame(ReservationStatus::READY_FOR_PICKUP, $reservation->getStatus());
        self::assertSame($scenario['copies'][0]->getId(), $reservation->getAssignedCopy()?->getId());
    }

    public function testOnlyOneActiveTransferCanUseACopy(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(TransferService::class);
        $service->start($scenario['copies'][0]->getId(), $scenario['pickupBranch']->getId());

        $this->expectException(TransferNotAllowedException::class);
        $service->start($scenario['copies'][0]->getId(), $scenario['pickupBranch']->getId());
    }

    public function testManualTransferCannotBypassWaitingReservationQueue(): void
    {
        $scenario = $this->createScenario();
        $reservation = new Reservation(
            $scenario['edition'],
            $scenario['members'][0],
            $scenario['branch'],
        );
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        $this->expectException(ReservationQueueNotEmptyException::class);
        static::getContainer()->get(TransferService::class)->start(
            $scenario['copies'][0]->getId(),
            $scenario['pickupBranch']->getId(),
        );
    }

    public function testTransferCannotBeReceivedBeforeItStarts(): void
    {
        $scenario = $this->createScenario();
        $service = static::getContainer()->get(TransferService::class);
        $transfer = $service->start($scenario['copies'][0]->getId(), $scenario['pickupBranch']->getId());

        $this->expectException(TransferNotAllowedException::class);
        $service->receive($transfer->getId(), $transfer->getStartedAt()->modify('-1 second'));
    }
}
