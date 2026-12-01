<?php

namespace App\Entity;

use App\Repository\PenaltyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: PenaltyRepository::class)]
#[ORM\Table(name: 'penalty')]
#[UniqueEntity(fields: ['loan'])]
#[Assert\Callback('validateLoanClosed')]
class Penalty
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Loan::class, inversedBy: 'penalty')]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Loan $loan;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^(?=.*[1-9])\d{1,6}\.\d{2}$/')]
    #[Assert\Positive]
    private string $amount;

    #[ORM\Column(name: 'assessed_at', type: 'datetime_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $assessedAt;

    public function __construct(Loan $loan, string $amount, ?\DateTimeImmutable $assessedAt = null)
    {
        $this->loan = $loan;
        $this->amount = $amount;
        $this->assessedAt = $assessedAt ?? new \DateTimeImmutable();
        $loan->setPenalty($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return sprintf('Pénalité #%s', $this->id ?? 'nouvelle');
    }

    public function getLoan(): Loan
    {
        return $this->loan;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function setAmount(string $amount): self
    {
        $this->amount = $amount;

        return $this;
    }

    public function getAssessedAt(): \DateTimeImmutable
    {
        return $this->assessedAt;
    }

    public function validateLoanClosed(ExecutionContextInterface $context): void
    {
        if ($this->loan->isActive()) {
            $context->buildViolation('A late penalty can be assessed only after the loan is closed.')
                ->atPath('loan')
                ->addViolation();
        }
    }
}
