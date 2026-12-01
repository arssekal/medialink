<?php

namespace App\Entity;

use App\Enum\EditionFormat;
use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[ORM\Table(name: 'edition')]
#[ORM\Index(name: 'idx_edition_work', columns: ['work_id'])]
#[ORM\UniqueConstraint(name: 'uniq_edition_isbn', columns: ['isbn'])]
#[UniqueEntity(fields: ['isbn'], ignoreNull: true)]
class Edition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Work::class, inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private Work $work;

    #[ORM\Column(length: 13, nullable: true)]
    #[Assert\Length(min: 10, max: 13)]
    #[Assert\Regex(pattern: '/^(?:\d{9}[\dX]|\d{13})$/')]
    private ?string $isbn = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Length(max: 180)]
    private ?string $publisher = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1000, max: 9999)]
    private ?int $publicationYear = null;

    #[ORM\Column(enumType: EditionFormat::class, length: 10)]
    private EditionFormat $format;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Url]
    #[Assert\Length(max: 500)]
    private ?string $coverUrl = null;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition')]
    private Collection $copies;

    /** @var Collection<int, EditionCredit> */
    #[ORM\OneToMany(targetEntity: EditionCredit::class, mappedBy: 'edition')]
    private Collection $credits;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'edition')]
    #[ORM\OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $reservations;

    public function __construct(Work $work, EditionFormat $format)
    {
        $this->work = $work;
        $this->format = $format;
        $this->copies = new ArrayCollection();
        $this->credits = new ArrayCollection();
        $this->reservations = new ArrayCollection();
        $work->addEdition($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        $format = match ($this->format) {
            EditionFormat::BOOK => 'Livre',
            EditionFormat::COMIC => 'Bande dessinée',
            EditionFormat::DVD => 'DVD',
        };

        return sprintf('%s — %s', $this->work->getTitle(), $format);
    }

    public function getWork(): Work
    {
        return $this->work;
    }

    public function setWork(Work $work): self
    {
        if ($this->work === $work) {
            return $this;
        }

        if (isset($this->work)) {
            $this->work->removeEdition($this);
        }

        $this->work = $work;
        $work->addEdition($this);

        return $this;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(?string $isbn): self
    {
        $normalized = $isbn === null ? null : strtoupper((string) preg_replace('/[\s-]+/', '', trim($isbn)));
        $this->isbn = $normalized === '' ? null : $normalized;

        return $this;
    }

    public function getPublisher(): ?string
    {
        return $this->publisher;
    }

    public function setPublisher(?string $publisher): self
    {
        $this->publisher = $publisher === null ? null : trim($publisher);

        return $this;
    }

    public function getPublicationYear(): ?int
    {
        return $this->publicationYear;
    }

    public function setPublicationYear(?int $publicationYear): self
    {
        $this->publicationYear = $publicationYear;

        return $this;
    }

    public function getFormat(): EditionFormat
    {
        return $this->format;
    }

    public function setFormat(EditionFormat $format): self
    {
        $this->format = $format;

        return $this;
    }

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setCoverUrl(?string $coverUrl): self
    {
        $this->coverUrl = $coverUrl === null ? null : trim($coverUrl);

        return $this;
    }

    /** @return Collection<int, Copy> */
    public function getCopies(): Collection
    {
        return $this->copies;
    }

    /** @return Collection<int, EditionCredit> */
    public function getCredits(): Collection
    {
        return $this->credits;
    }

    /** @return Collection<int, Reservation> */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function addCopy(Copy $copy): self
    {
        if (!$this->copies->contains($copy)) {
            $this->copies->add($copy);
        }

        return $this;
    }

    public function removeCopy(Copy $copy): self
    {
        $this->copies->removeElement($copy);

        return $this;
    }

    public function addCredit(EditionCredit $credit): self
    {
        if (!$this->credits->contains($credit)) {
            $this->credits->add($credit);
        }

        return $this;
    }

    public function removeCredit(EditionCredit $credit): self
    {
        $this->credits->removeElement($credit);

        return $this;
    }

    public function addReservation(Reservation $reservation): self
    {
        if (!$this->reservations->contains($reservation)) {
            $this->reservations->add($reservation);
        }

        return $this;
    }

    public function isFirstWaitingReservation(Reservation $reservation): bool
    {
        if ($reservation->getId() === null) {
            return false;
        }

        $waiting = array_values(array_filter(
            $this->reservations->toArray(),
            static fn (Reservation $queued): bool => $queued->isWaiting() && $queued->getId() !== null,
        ));

        usort($waiting, static function (Reservation $left, Reservation $right): int {
            $createdAtOrder = $left->getCreatedAt() <=> $right->getCreatedAt();

            if ($createdAtOrder !== 0) {
                return $createdAtOrder;
            }

            return ($left->getId() ?? PHP_INT_MAX) <=> ($right->getId() ?? PHP_INT_MAX);
        });

        return isset($waiting[0]) && $waiting[0] === $reservation;
    }
}
