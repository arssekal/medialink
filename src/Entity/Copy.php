<?php

namespace App\Entity;

use App\Enum\CopyCondition;
use App\Enum\LoanStatus;
use App\Enum\TransferStatus;
use App\Enum\ReservationStatus;
use App\Repository\CopyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\Table(name: 'copy')]
#[ORM\Index(name: 'idx_copy_edition_condition', columns: ['edition_id', 'condition'])]
#[ORM\Index(name: 'idx_copy_branch_condition', columns: ['branch_id', 'condition'])]
#[UniqueEntity(fields: ['inventoryCode'])]
#[Assert\Callback('validateCirculationState')]
class Copy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Edition::class, inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Edition $edition;

    #[ORM\ManyToOne(targetEntity: Branch::class, inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Branch $branch;

    #[ORM\Column(name: 'inventory_code', length: 64, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    private string $inventoryCode;

    #[ORM\Column(name: '`condition`', enumType: CopyCondition::class, length: 10)]
    private CopyCondition $condition = CopyCondition::GOOD;

    /** @var Collection<int, Loan> */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'copy')]
    private Collection $loans;

    #[ORM\OneToOne(targetEntity: Reservation::class, mappedBy: 'assignedCopy')]
    private ?Reservation $assignedReservation = null;

    /** @var Collection<int, Transfer> */
    #[ORM\OneToMany(targetEntity: Transfer::class, mappedBy: 'copy')]
    private Collection $transfers;

    public function __construct(Edition $edition, Branch $branch, string $inventoryCode)
    {
        $this->edition = $edition;
        $this->inventoryCode = trim($inventoryCode);
        $this->loans = new ArrayCollection();
        $this->transfers = new ArrayCollection();
        $edition->addCopy($this);
        $branch->addCopy($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->inventoryCode;
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function setEdition(Edition $edition): self
    {
        if ($this->edition === $edition) {
            return $this;
        }

        if (isset($this->edition)) {
            $this->edition->removeCopy($this);
        }

        $this->edition = $edition;
        $edition->addCopy($this);

        return $this;
    }

    public function getBranch(): Branch
    {
        return $this->branch;
    }

    public function setBranch(Branch $branch): self
    {
        if (isset($this->branch) && $this->branch !== $branch) {
            $this->branch->removeCopy($this);
        }

        $this->branch = $branch;
        $branch->addCopy($this);

        return $this;
    }

    public function getInventoryCode(): string
    {
        return $this->inventoryCode;
    }

    public function setInventoryCode(string $inventoryCode): self
    {
        $this->inventoryCode = trim($inventoryCode);

        return $this;
    }

    public function getCondition(): CopyCondition
    {
        return $this->condition;
    }

    public function markDamaged(): self
    {
        if ($this->condition === CopyCondition::LOST) {
            throw new \LogicException('A lost copy cannot be marked damaged.');
        }

        $this->condition = CopyCondition::DAMAGED;
        $this->releaseAssignedCirculation();

        return $this;
    }

    public function restore(): self
    {
        if ($this->condition !== CopyCondition::DAMAGED) {
            throw new \LogicException('Only a damaged copy can be restored.');
        }

        $this->condition = CopyCondition::GOOD;

        return $this;
    }

    public function markLost(\DateTimeImmutable $lostAt): self
    {
        foreach ($this->loans as $loan) {
            if ($loan->isActive()) {
                $loan->declareLost($lostAt);
            }
        }

        $this->releaseAssignedCirculation();
        $this->condition = CopyCondition::LOST;

        return $this;
    }

    /** @return Collection<int, Loan> */
    public function getLoans(): Collection
    {
        return $this->loans;
    }

    public function getAssignedReservation(): ?Reservation
    {
        return $this->assignedReservation;
    }

    /** @return Collection<int, Transfer> */
    public function getTransfers(): Collection
    {
        return $this->transfers;
    }

    public function addLoan(Loan $loan): self
    {
        if (!$this->loans->contains($loan)) {
            if ($loan->isActive()) {
                foreach ($this->loans as $existingLoan) {
                    if ($existingLoan->isActive()) {
                        throw new \LogicException('A copy cannot have multiple active loans.');
                    }
                }
            }

            $this->loans->add($loan);
        }

        return $this;
    }

    public function addAssignedReservation(Reservation $reservation): self
    {
        if ($this->assignedReservation !== null && $this->assignedReservation !== $reservation) {
            throw new \LogicException('A copy can be assigned to only one active reservation.');
        }

        $this->assignedReservation = $reservation;

        return $this;
    }

    public function removeAssignedReservation(Reservation $reservation): self
    {
        if ($this->assignedReservation === $reservation) {
            $this->assignedReservation = null;
        }

        return $this;
    }

    public function addTransfer(Transfer $transfer): self
    {
        if (!$this->transfers->contains($transfer)) {
            if ($transfer->getStatus() === TransferStatus::IN_TRANSIT) {
                foreach ($this->transfers as $existingTransfer) {
                    if ($existingTransfer->getStatus() === TransferStatus::IN_TRANSIT) {
                        throw new \LogicException('A copy cannot have multiple active transfers.');
                    }
                }
            }

            $this->transfers->add($transfer);
        }

        return $this;
    }

    public function isAvailable(): bool
    {
        if ($this->condition !== CopyCondition::GOOD) {
            return false;
        }

        foreach ($this->loans as $loan) {
            if ($loan->getStatus() === LoanStatus::ACTIVE) {
                return false;
            }
        }

        if ($this->assignedReservation !== null
            && in_array($this->assignedReservation->getStatus(), [ReservationStatus::IN_TRANSIT, ReservationStatus::READY_FOR_PICKUP], true)) {
            return false;
        }

        foreach ($this->transfers as $transfer) {
            if ($transfer->getStatus() === TransferStatus::IN_TRANSIT) {
                return false;
            }
        }

        return true;
    }

    public function validateCirculationState(ExecutionContextInterface $context): void
    {
        if ($this->condition !== CopyCondition::LOST) {
            return;
        }

        foreach ($this->loans as $loan) {
            if ($loan->isActive()) {
                $context->buildViolation('A lost copy cannot have an active loan.')
                    ->atPath('condition')
                    ->addViolation();

                return;
            }
        }
    }

    private function releaseAssignedCirculation(): void
    {
        foreach ($this->transfers as $transfer) {
            if ($transfer->getStatus() === TransferStatus::IN_TRANSIT) {
                $transfer->cancel();
            }
        }

        if ($this->assignedReservation !== null
            && in_array($this->assignedReservation->getStatus(), [ReservationStatus::IN_TRANSIT, ReservationStatus::READY_FOR_PICKUP], true)) {
            $this->assignedReservation->returnToQueueWhenCopyUnavailable();
        }
    }
}
