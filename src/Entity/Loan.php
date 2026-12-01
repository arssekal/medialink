<?php

namespace App\Entity;

use App\Enum\LoanStatus;
use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Table(name: 'loan')]
#[ORM\Index(name: 'idx_loan_copy_status', columns: ['copy_id', 'status'])]
#[ORM\Index(name: 'idx_loan_member_status', columns: ['member_profile_id', 'status'])]
#[ORM\Index(name: 'idx_loan_due_status', columns: ['due_at', 'status'])]
#[Assert\Callback('validateLifecycle')]
class Loan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Copy::class, inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Copy $copy;

    #[ORM\ManyToOne(targetEntity: MemberProfile::class, inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private MemberProfile $memberProfile;

    #[ORM\Column(enumType: LoanStatus::class, length: 10)]
    private LoanStatus $status = LoanStatus::ACTIVE;

    #[ORM\Column(name: 'borrowed_at', type: 'datetime_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $borrowedAt;

    #[ORM\Column(name: 'due_at', type: 'datetime_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(name: 'returned_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(name: 'lost_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lostAt = null;

    #[ORM\Column(name: 'renewal_count', type: 'integer', options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $renewalCount = 0;

    #[ORM\OneToOne(targetEntity: Penalty::class, mappedBy: 'loan')]
    private ?Penalty $penalty = null;

    public function __construct(
        Copy $copy,
        MemberProfile $memberProfile,
        \DateTimeImmutable $borrowedAt,
        \DateTimeImmutable $dueAt,
    ) {
        $this->copy = $copy;
        $this->memberProfile = $memberProfile;
        $this->borrowedAt = $borrowedAt;
        $this->dueAt = $dueAt;
        $copy->addLoan($this);
        $memberProfile->addLoan($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return sprintf('Prêt #%s — %s', $this->id ?? 'nouveau', $this->copy->getInventoryCode());
    }

    public function getCopy(): Copy
    {
        return $this->copy;
    }

    public function getMemberProfile(): MemberProfile
    {
        return $this->memberProfile;
    }

    public function getStatus(): LoanStatus
    {
        return $this->status;
    }

    public function getBorrowedAt(): \DateTimeImmutable
    {
        return $this->borrowedAt;
    }

    public function getDueAt(): \DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(\DateTimeImmutable $dueAt): self
    {
        if ($this->status !== LoanStatus::ACTIVE || $dueAt <= $this->dueAt) {
            throw new \LogicException('Only an active loan can be extended to a later due date.');
        }

        $this->dueAt = $dueAt;
        ++$this->renewalCount;

        return $this;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function getLostAt(): ?\DateTimeImmutable
    {
        return $this->lostAt;
    }

    public function getRenewalCount(): int
    {
        return $this->renewalCount;
    }

    public function getPenalty(): ?Penalty
    {
        return $this->penalty;
    }

    public function setPenalty(?Penalty $penalty): self
    {
        $this->penalty = $penalty;

        return $this;
    }

    public function return(\DateTimeImmutable $returnedAt): self
    {
        $this->assertActive();
        $this->status = LoanStatus::RETURNED;
        $this->returnedAt = $returnedAt;

        return $this;
    }

    public function declareLost(\DateTimeImmutable $lostAt): self
    {
        $this->assertActive();
        $this->status = LoanStatus::LOST;
        $this->lostAt = $lostAt;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->status === LoanStatus::ACTIVE;
    }

    public function validateLifecycle(ExecutionContextInterface $context): void
    {
        if ($this->dueAt <= $this->borrowedAt) {
            $context->buildViolation('The due date must be after the borrowing date.')
                ->atPath('dueAt')
                ->addViolation();
        }

        if (($this->returnedAt !== null && $this->returnedAt < $this->borrowedAt)
            || ($this->lostAt !== null && $this->lostAt < $this->borrowedAt)) {
            $context->buildViolation('A loan cannot be closed before it starts.')
                ->atPath('returnedAt')
                ->addViolation();
        }

        if (($this->status === LoanStatus::ACTIVE && ($this->returnedAt !== null || $this->lostAt !== null))
            || ($this->status === LoanStatus::RETURNED && ($this->returnedAt === null || $this->lostAt !== null))
            || ($this->status === LoanStatus::LOST && ($this->lostAt === null || $this->returnedAt !== null))) {
            $context->buildViolation('The loan status and closure dates are inconsistent.')
                ->atPath('status')
                ->addViolation();
        }
    }

    private function assertActive(): void
    {
        if ($this->status !== LoanStatus::ACTIVE) {
            throw new \LogicException('A closed loan cannot change lifecycle state.');
        }
    }
}
