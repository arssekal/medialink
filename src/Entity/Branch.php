<?php

namespace App\Entity;

use App\Repository\BranchRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: BranchRepository::class)]
#[ORM\Table(name: 'branch')]
#[ORM\Index(name: 'idx_branch_name', columns: ['name'])]
#[UniqueEntity(fields: ['code'])]
class Branch
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(length: 32, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private string $code;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $address;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'branch')]
    private Collection $copies;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'pickupBranch')]
    private Collection $pickupReservations;

    /** @var Collection<int, Transfer> */
    #[ORM\OneToMany(targetEntity: Transfer::class, mappedBy: 'sourceBranch')]
    private Collection $outgoingTransfers;

    /** @var Collection<int, Transfer> */
    #[ORM\OneToMany(targetEntity: Transfer::class, mappedBy: 'destinationBranch')]
    private Collection $incomingTransfers;

    public function __construct(string $code, string $name, string $address)
    {
        $this->code = trim($code);
        $this->name = trim($name);
        $this->address = trim($address);
        $this->copies = new ArrayCollection();
        $this->pickupReservations = new ArrayCollection();
        $this->outgoingTransfers = new ArrayCollection();
        $this->incomingTransfers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = trim($code);

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = trim($name);

        return $this;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function setAddress(string $address): self
    {
        $this->address = trim($address);

        return $this;
    }

    /** @return Collection<int, Copy> */
    public function getCopies(): Collection
    {
        return $this->copies;
    }

    /** @return Collection<int, Reservation> */
    public function getPickupReservations(): Collection
    {
        return $this->pickupReservations;
    }

    /** @return Collection<int, Transfer> */
    public function getOutgoingTransfers(): Collection
    {
        return $this->outgoingTransfers;
    }

    /** @return Collection<int, Transfer> */
    public function getIncomingTransfers(): Collection
    {
        return $this->incomingTransfers;
    }

    public function addCopy(Copy $copy): self
    {
        if (!$this->copies->contains($copy)) {
            $this->copies->add($copy);
            $copy->setBranch($this);
        }

        return $this;
    }

    public function removeCopy(Copy $copy): self
    {
        $this->copies->removeElement($copy);

        return $this;
    }

    public function addPickupReservation(Reservation $reservation): self
    {
        if (!$this->pickupReservations->contains($reservation)) {
            $this->pickupReservations->add($reservation);
        }

        return $this;
    }

    public function addOutgoingTransfer(Transfer $transfer): self
    {
        if (!$this->outgoingTransfers->contains($transfer)) {
            $this->outgoingTransfers->add($transfer);
        }

        return $this;
    }

    public function addIncomingTransfer(Transfer $transfer): self
    {
        if (!$this->incomingTransfers->contains($transfer)) {
            $this->incomingTransfers->add($transfer);
        }

        return $this;
    }
}
