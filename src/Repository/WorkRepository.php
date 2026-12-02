<?php

namespace App\Repository;

use App\Entity\Work;
use App\Enum\CopyCondition;
use App\Enum\EditionFormat;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Work> */
class WorkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Work::class);
    }

    /** @return list<Work> */
    public function findExactTitle(string $title): array
    {
        return $this->createQueryBuilder('work')
            ->where('LOWER(TRIM(work.title)) = :title')
            ->setParameter('title', mb_strtolower(trim($title)))
            ->orderBy('work.id', 'DESC')
            ->setMaxResults(20)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{items: list<Work>, total: int}
     */
    public function searchCatalogue(
        string $search,
        ?EditionFormat $format,
        ?int $branchId,
        ?bool $available,
        int $page,
        int $pageSize,
    ): array {
        $queryBuilder = $this->createQueryBuilder('work')
            ->innerJoin('work.editions', 'edition')
            ->leftJoin('work.authors', 'workAuthor')
            ->leftJoin('workAuthor.contributor', 'contributor');

        if ($search !== '') {
            $queryBuilder
                ->andWhere('(LOWER(work.title) LIKE :term OR LOWER(contributor.displayName) LIKE :term OR edition.isbn LIKE :isbn)')
                ->setParameter('term', '%'.mb_strtolower($search).'%')
                ->setParameter('isbn', '%'.str_replace([' ', '-'], '', strtoupper($search)).'%');
        }

        if ($format !== null) {
            $queryBuilder
                ->andWhere('edition.format = :format')
                ->setParameter('format', $format->value);
        }

        if ($branchId !== null || $available !== null) {
            $queryBuilder->innerJoin('edition.copies', 'catalogueCopy');
        }

        if ($branchId !== null) {
            $queryBuilder->innerJoin('catalogueCopy.branch', 'catalogueBranch')
                ->andWhere('catalogueBranch.id = :branchId')
                ->setParameter('branchId', $branchId);
        }

        if ($available !== null) {
            $this->applyAvailabilityFilter($queryBuilder, $available);
        }

        $counter = clone $queryBuilder;
        $total = (int) $counter
            ->select('COUNT(DISTINCT work.id)')
            ->getQuery()
            ->getSingleScalarResult();

        if ($total === 0) {
            return ['items' => [], 'total' => 0];
        }

        $idRows = (clone $queryBuilder)
            ->select('DISTINCT work.id AS id, work.title AS title')
            ->orderBy('work.title', 'ASC')
            ->addOrderBy('work.id', 'ASC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getScalarResult();
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $idRows);

        $items = $this->createQueryBuilder('work')
            ->select('work, workAuthor, contributor, edition, copy, branch')
            ->leftJoin('work.authors', 'workAuthor')
            ->leftJoin('workAuthor.contributor', 'contributor')
            ->leftJoin('work.editions', 'edition')
            ->leftJoin('edition.copies', 'copy')
            ->leftJoin('copy.branch', 'branch')
            ->where('work.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('work.title', 'ASC')
            ->addOrderBy('workAuthor.displayOrder', 'ASC')
            ->addOrderBy('edition.id', 'ASC')
            ->addOrderBy('copy.inventoryCode', 'ASC')
            ->getQuery()
            ->getResult();

        return ['items' => $items, 'total' => $total];
    }

    private function applyAvailabilityFilter(QueryBuilder $queryBuilder, bool $available): void
    {
        $availability = 'catalogueCopy.condition = :good'
            .' AND NOT EXISTS (SELECT loan.id FROM App\Entity\Loan loan'
            .' WHERE loan.copy = catalogueCopy AND loan.status = :activeLoan)'
            .' AND NOT EXISTS (SELECT reservation.id FROM App\Entity\Reservation reservation'
            .' WHERE reservation.assignedCopy = catalogueCopy'
            .' AND reservation.status IN (:activeReservations))'
            .' AND NOT EXISTS (SELECT transfer.id FROM App\Entity\Transfer transfer'
            .' WHERE transfer.copy = catalogueCopy AND transfer.status = :activeTransfer)';

        $queryBuilder
            ->setParameter('good', CopyCondition::GOOD->value)
            ->setParameter('activeLoan', LoanStatus::ACTIVE->value)
            ->setParameter('activeReservations', [
                ReservationStatus::IN_TRANSIT->value,
                ReservationStatus::READY_FOR_PICKUP->value,
            ])
            ->setParameter('activeTransfer', TransferStatus::IN_TRANSIT->value);

        if ($available) {
            $queryBuilder->andWhere($availability);

            return;
        }

        $queryBuilder->andWhere('NOT ('.$availability.')');
    }
}
