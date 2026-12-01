<?php

namespace App\Entity;

use App\Enum\CopyCondition;
use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Table(name: 'reservation')]
#[ORM\Index(name: 'idx_reservation_edition_queue', columns: ['edition_id', 'status', 'created_at', 'id'])]
#[ORM\Index(name: 'idx_reservation_member_status', columns: ['member_profile_id', 'status'])]
#[ORM\Index(name: 'idx_reservation_pickup_status', columns: ['pickup_branch_id', 'status'])]
#[ORM\UniqueConstraint(name: 'uniq_reservation_assigned_copy', columns: ['assigned_copy_id'])]
#[Assert\Callback('validateLifecycle')]
class Reservation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Edition::class, inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Edition $edition;

    #[ORM\ManyToOne(targetEntity: MemberProfile::class, inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private MemberProfile $memberProfile;

    #[ORM\ManyToOne(targetEntity: Branch::class, inversedBy: 'pickupReservations')]
    #[ORM\JoinColumn(name: 'pickup_branch_id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Branch $pickupBranch;

    #[ORM\OneToOne(targetEntity: Copy::class, inversedBy: 'assignedReservation')]
    #[ORM\JoinColumn(name: 'assigned_copy_id', nullable: true, unique: true, onDelete: 'RESTRICT')]
    private ?Copy $assignedCopy = null;

    #[ORM\Column(enumType: ReservationStatus::class, length: 20)]
    private ReservationStatus $status = ReservationStatus::WAITING;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'ready_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    #[ORM\Column(name: 'hold_until', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $holdUntil = null;

    public function __construct(
        Edition $edition,
        MemberProfile $memberProfile,
        Branch $pickupBranch,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        $this->edition = $edition;
        $this->memberProfile = $memberProfile;
        $this->pickupBranch = $pickupBranch;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $edition->addReservation($this);
        $memberProfile->addReservation($this);
        $pickupBranch->addPickupReservation($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return sprintf('Réservation #%s — %s', $this->id ?? 'nouvelle', $this->edition);
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function getMemberProfile(): MemberProfile
    {
        return $this->memberProfile;
    }

    public function getPickupBranch(): Branch
    {
        return $this->pickupBranch;
    }

    public function getAssignedCopy(): ?Copy
    {
        return $this->assignedCopy;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReadyAt(): ?\DateTimeImmutable
    {
        return $this->readyAt;
    }

    public function getHoldUntil(): ?\DateTimeImmutable
    {
        return $this->holdUntil;
    }

    public function isWaiting(): bool
    {
        return $this->status === ReservationStatus::WAITING;
    }

    public function assignToCopy(Copy $copy, ?\DateTimeImmutable $assignedAt = null): self
    {
        if (!$this->isWaiting()) {
            throw new \LogicException('Only a waiting reservation can be assigned a copy.');
        }

        if ($copy->getEdition() !== $this->edition) {
            throw new \LogicException('The assigned copy must belong to the reserved edition.');
        }

        if (!$this->edition->isFirstWaitingReservation($this)) {
            throw new \LogicException('Copies must be assigned in FIFO reservation order.');
        }

        if ($copy->getCondition() !== CopyCondition::GOOD || !$copy->isAvailable()) {
            throw new \LogicException('Only an available copy in good condition can be assigned.');
        }

        $this->setAssignedCopy($copy);

        if ($copy->getBranch() === $this->pickupBranch) {
            $this->status = ReservationStatus::READY_FOR_PICKUP;
            $this->setPickupWindow($assignedAt ?? new \DateTimeImmutable());
        } else {
            $this->status = ReservationStatus::IN_TRANSIT;
        }

        return $this;
    }

    public function markReadyForPickup(\DateTimeImmutable $readyAt): self
    {
        if ($this->status !== ReservationStatus::IN_TRANSIT
            || $this->assignedCopy === null
            || $this->assignedCopy->getBranch() !== $this->pickupBranch) {
            throw new \LogicException('Only an arriving assigned copy can be made ready for pickup.');
        }

        $this->status = ReservationStatus::READY_FOR_PICKUP;
        $this->setPickupWindow($readyAt);

        return $this;
    }

    public function fulfill(): self
    {
        if ($this->status !== ReservationStatus::READY_FOR_PICKUP) {
            throw new \LogicException('Only a ready reservation can be fulfilled.');
        }

        $this->status = ReservationStatus::FULFILLED;
        $this->setAssignedCopy(null);

        return $this;
    }

    public function cancel(): self
    {
        if (in_array($this->status, [ReservationStatus::FULFILLED, ReservationStatus::CANCELLED, ReservationStatus::EXPIRED], true)) {
            throw new \LogicException('A completed reservation cannot be cancelled.');
        }

        $this->status = ReservationStatus::CANCELLED;
        $this->setAssignedCopy(null);

        return $this;
    }

    public function expire(\DateTimeImmutable $expiredAt): self
    {
        if ($this->status !== ReservationStatus::READY_FOR_PICKUP
            || $this->holdUntil === null
            || $expiredAt < $this->holdUntil) {
            throw new \LogicException('A reservation can expire only after its pickup window ends.');
        }

        $this->status = ReservationStatus::EXPIRED;
        $this->setAssignedCopy(null);

        return $this;
    }

    public function returnToQueue(): self
    {
        if ($this->status !== ReservationStatus::IN_TRANSIT) {
            throw new \LogicException('Only an in-transit reservation can return to the queue.');
        }

        return $this->returnToQueueWhenCopyUnavailable();
    }

    public function returnToQueueWhenCopyUnavailable(): self
    {
        if (!in_array($this->status, [ReservationStatus::IN_TRANSIT, ReservationStatus::READY_FOR_PICKUP], true)) {
            throw new \LogicException('Only an actively assigned reservation can return to the queue.');
        }

        $this->setAssignedCopy(null);
        $this->readyAt = null;
        $this->holdUntil = null;
        $this->status = ReservationStatus::WAITING;

        return $this;
    }

    public function validateLifecycle(ExecutionContextInterface $context): void
    {
        $assigned = $this->assignedCopy !== null;
        $expectsAssignment = in_array($this->status, [ReservationStatus::IN_TRANSIT, ReservationStatus::READY_FOR_PICKUP], true);
        $expectsPickupWindow = $this->status === ReservationStatus::READY_FOR_PICKUP;
        $mustNotHavePickupWindow = in_array($this->status, [ReservationStatus::WAITING, ReservationStatus::IN_TRANSIT], true);

        if ($assigned && $this->assignedCopy?->getEdition() !== $this->edition) {
            $context->buildViolation('The assigned copy must belong to the reserved edition.')
                ->atPath('assignedCopy')
                ->addViolation();
        }

        if ($assigned !== $expectsAssignment) {
            $context->buildViolation('The reservation status and assigned copy are inconsistent.')
                ->atPath('assignedCopy')
                ->addViolation();
        }

        if ($this->status === ReservationStatus::READY_FOR_PICKUP
            && $this->assignedCopy?->getBranch() !== $this->pickupBranch) {
            $context->buildViolation('A ready copy must be at its pickup branch.')
                ->atPath('assignedCopy')
                ->addViolation();
        }

        if ($this->status === ReservationStatus::IN_TRANSIT
            && $this->assignedCopy?->getBranch() === $this->pickupBranch) {
            $context->buildViolation('A copy at the pickup branch must be marked ready.')
                ->atPath('status')
                ->addViolation();
        }

        if (($this->readyAt !== null && $this->holdUntil === null)
            || ($this->readyAt === null && $this->holdUntil !== null)
            || ($expectsPickupWindow && ($this->readyAt === null || $this->holdUntil === null))
            || ($mustNotHavePickupWindow && ($this->readyAt !== null || $this->holdUntil !== null))
            || ($this->readyAt !== null && $this->holdUntil !== null && $this->holdUntil <= $this->readyAt)) {
            $context->buildViolation('The reservation status and pickup-window dates are inconsistent.')
                ->atPath('readyAt')
                ->addViolation();
        }
    }

    private function setAssignedCopy(?Copy $copy): void
    {
        if ($this->assignedCopy === $copy) {
            return;
        }

        if ($copy !== null && $copy->getAssignedReservation() !== null && $copy->getAssignedReservation() !== $this) {
            throw new \LogicException('A copy can be assigned to only one active reservation.');
        }

        $this->assignedCopy?->removeAssignedReservation($this);
        $this->assignedCopy = $copy;
        $copy?->addAssignedReservation($this);
    }

    private function setPickupWindow(\DateTimeImmutable $readyAt): void
    {
        $this->readyAt = $readyAt;
        $this->holdUntil = $readyAt->modify('+48 hours');
    }
}
