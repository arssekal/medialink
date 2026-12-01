<?php

namespace App\Entity;

use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: TransferRepository::class)]
#[ORM\Table(name: 'transfer')]
#[ORM\Index(name: 'idx_transfer_copy_status', columns: ['copy_id', 'status'])]
#[ORM\Index(name: 'idx_transfer_destination_status', columns: ['destination_branch_id', 'status'])]
#[Assert\Callback('validateBranches')]
class Transfer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Copy::class, inversedBy: 'transfers')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Copy $copy;

    #[ORM\ManyToOne(targetEntity: Branch::class, inversedBy: 'outgoingTransfers')]
    #[ORM\JoinColumn(name: 'source_branch_id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Branch $sourceBranch;

    #[ORM\ManyToOne(targetEntity: Branch::class, inversedBy: 'incomingTransfers')]
    #[ORM\JoinColumn(name: 'destination_branch_id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Branch $destinationBranch;

    #[ORM\Column(enumType: TransferStatus::class, length: 12)]
    private TransferStatus $status = TransferStatus::IN_TRANSIT;

    #[ORM\Column(name: 'started_at', type: 'datetime_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(name: 'received_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    public function __construct(
        Copy $copy,
        Branch $sourceBranch,
        Branch $destinationBranch,
        ?\DateTimeImmutable $startedAt = null,
    ) {
        if ($sourceBranch === $destinationBranch) {
            throw new \InvalidArgumentException('A transfer must have different source and destination branches.');
        }

        if ($copy->getBranch() !== $sourceBranch) {
            throw new \InvalidArgumentException('A transfer must start at the copy current branch.');
        }

        $this->copy = $copy;
        $this->sourceBranch = $sourceBranch;
        $this->destinationBranch = $destinationBranch;
        $this->startedAt = $startedAt ?? new \DateTimeImmutable();
        $copy->addTransfer($this);
        $sourceBranch->addOutgoingTransfer($this);
        $destinationBranch->addIncomingTransfer($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return sprintf('Transfert #%s — %s', $this->id ?? 'nouveau', $this->copy->getInventoryCode());
    }

    public function getCopy(): Copy
    {
        return $this->copy;
    }

    public function getSourceBranch(): Branch
    {
        return $this->sourceBranch;
    }

    public function getDestinationBranch(): Branch
    {
        return $this->destinationBranch;
    }

    public function getStatus(): TransferStatus
    {
        return $this->status;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getReceivedAt(): ?\DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function receive(\DateTimeImmutable $receivedAt): self
    {
        if ($this->status !== TransferStatus::IN_TRANSIT || $receivedAt < $this->startedAt) {
            throw new \LogicException('Only an in-transit transfer can be received after it starts.');
        }

        $this->status = TransferStatus::RECEIVED;
        $this->receivedAt = $receivedAt;
        $this->copy->setBranch($this->destinationBranch);

        return $this;
    }

    public function cancel(): self
    {
        if ($this->status !== TransferStatus::IN_TRANSIT) {
            throw new \LogicException('Only an in-transit transfer can be cancelled.');
        }

        $this->status = TransferStatus::CANCELLED;

        return $this;
    }

    public function validateBranches(ExecutionContextInterface $context): void
    {
        if ($this->sourceBranch === $this->destinationBranch) {
            $context->buildViolation('The source and destination branches must differ.')
                ->atPath('destinationBranch')
                ->addViolation();
        }

        if (($this->status === TransferStatus::IN_TRANSIT && $this->receivedAt !== null)
            || ($this->status === TransferStatus::RECEIVED && $this->receivedAt === null)) {
            $context->buildViolation('The transfer status and received date are inconsistent.')
                ->atPath('receivedAt')
                ->addViolation();
        }

        $expectedBranch = $this->status === TransferStatus::RECEIVED
            ? $this->destinationBranch
            : $this->sourceBranch;

        if ($this->copy->getBranch() !== $expectedBranch) {
            $context->buildViolation('The copy location does not match the transfer state.')
                ->atPath('copy')
                ->addViolation();
        }

        if ($this->receivedAt !== null && $this->receivedAt < $this->startedAt) {
            $context->buildViolation('A transfer cannot be received before it starts.')
                ->atPath('receivedAt')
                ->addViolation();
        }
    }
}
