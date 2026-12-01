<?php

namespace App\Service;

use App\Enum\EditionFormat;
use Doctrine\DBAL\Connection;

final class StatisticsService
{
    private const TOP_DOCUMENT_LIMIT = 10;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{
     *     inventory_count: int,
     *     member_count: int,
     *     active_loan_count: int,
     *     overdue_loan_count: int,
     *     period_loan_count: int,
     *     rotation_rate: float,
     *     top_documents: list<array{id: int, title: string, loan_count: int}>,
     *     never_borrowed_documents: list<array{id: int, title: string}>,
     *     never_borrowed_count: int,
     *     monthly_activity: list<array{month: string, label: string, loan_count: int}>,
     *     loans_by_format: list<array{format: string, label: string, loan_count: int}>
     * }
     */
    public function getDashboardStatistics(
        \DateTimeImmutable $startDate,
        \DateTimeImmutable $endDate,
        ?int $branchId = null,
        ?\DateTimeImmutable $asOf = null,
    ): array {
        if ($startDate > $endDate) {
            throw new \InvalidArgumentException('The statistics start date must not follow the end date.');
        }

        $asOf ??= new \DateTimeImmutable();
        $start = $startDate->setTime(0, 0);
        $endExclusive = $endDate->modify('+1 day')->setTime(0, 0);
        $branchPredicate = $branchId === null ? '' : ' AND c.branch_id = :branchId';
        $loanBranchPredicate = $branchId === null ? '' : ' AND c.branch_id = :branchId';
        $branchParameters = $branchId === null ? [] : ['branchId' => $branchId];

        $inventoryCount = $this->count(
            'SELECT COUNT(*) FROM `copy` c WHERE 1 = 1'.$branchPredicate,
            $branchParameters,
        );
        $memberCount = $this->count('SELECT COUNT(*) FROM member_profile');
        $activeLoanCount = $this->count(
            'SELECT COUNT(*) FROM loan l INNER JOIN `copy` c ON c.id = l.copy_id WHERE l.status = :active'.$loanBranchPredicate,
            ['active' => 'ACTIVE'] + $branchParameters,
        );
        $overdueLoanCount = $this->count(
            'SELECT COUNT(*) FROM loan l INNER JOIN `copy` c ON c.id = l.copy_id WHERE l.status = :active AND l.due_at < :today'.$loanBranchPredicate,
            ['active' => 'ACTIVE', 'today' => $asOf->setTime(0, 0)->format('Y-m-d H:i:s')] + $branchParameters,
        );

        $periodParameters = [
            'startDate' => $start->format('Y-m-d H:i:s'),
            'endDate' => $endExclusive->format('Y-m-d H:i:s'),
        ] + $branchParameters;
        $periodLoanCount = $this->count(
            'SELECT COUNT(*) FROM loan l INNER JOIN `copy` c ON c.id = l.copy_id WHERE l.borrowed_at >= :startDate AND l.borrowed_at < :endDate'.$loanBranchPredicate,
            $periodParameters,
        );

        return [
            'inventory_count' => $inventoryCount,
            'member_count' => $memberCount,
            'active_loan_count' => $activeLoanCount,
            'overdue_loan_count' => $overdueLoanCount,
            'period_loan_count' => $periodLoanCount,
            'rotation_rate' => $inventoryCount === 0 ? 0.0 : round($periodLoanCount / $inventoryCount, 2),
            'top_documents' => $this->findTopDocuments($start, $endExclusive, $branchId),
            'never_borrowed_documents' => $this->findNeverBorrowedDocuments($branchId),
            'never_borrowed_count' => $this->countNeverBorrowedDocuments($branchId),
            'monthly_activity' => $this->findMonthlyActivity($start, $endExclusive, $startDate, $endDate, $branchId),
            'loans_by_format' => $this->findLoansByFormat($start, $endExclusive, $branchId),
        ];
    }

    /** @param array<string, int|string> $parameters */
    private function count(string $sql, array $parameters = []): int
    {
        return (int) $this->connection->executeQuery($sql, $parameters)->fetchOne();
    }

    /**
     * @return list<array{id: int, title: string, loan_count: int}>
     */
    private function findTopDocuments(
        \DateTimeImmutable $start,
        \DateTimeImmutable $endExclusive,
        ?int $branchId,
    ): array {
        $branchPredicate = $branchId === null ? '' : ' AND c.branch_id = :branchId';
        $parameters = [
            'startDate' => $start->format('Y-m-d H:i:s'),
            'endDate' => $endExclusive->format('Y-m-d H:i:s'),
        ];
        if ($branchId !== null) {
            $parameters['branchId'] = $branchId;
        }

        $rows = $this->connection->executeQuery(
            'SELECT w.id, w.title, COUNT(l.id) AS loan_count
             FROM loan l
             INNER JOIN `copy` c ON c.id = l.copy_id
             INNER JOIN edition e ON e.id = c.edition_id
             INNER JOIN `work` w ON w.id = e.work_id
             WHERE l.borrowed_at >= :startDate AND l.borrowed_at < :endDate'.$branchPredicate.'
             GROUP BY w.id, w.title
             ORDER BY loan_count DESC, w.title ASC, w.id ASC
             LIMIT '.self::TOP_DOCUMENT_LIMIT,
            $parameters,
        )->fetchAllAssociative();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'loan_count' => (int) $row['loan_count'],
        ], $rows);
    }

    /**
     * @return list<array{id: int, title: string}>
     */
    private function findNeverBorrowedDocuments(?int $branchId): array
    {
        $branchPredicate = $branchId === null ? '' : ' AND branch_copy.branch_id = :branchId';
        $parameters = $branchId === null ? [] : ['branchId' => $branchId];
        $rows = $this->connection->executeQuery(
            'SELECT w.id, w.title
             FROM `work` w
             WHERE EXISTS (
                 SELECT 1 FROM edition e
                 INNER JOIN `copy` branch_copy ON branch_copy.edition_id = e.id
                 WHERE e.work_id = w.id'.$branchPredicate.'
             )
             AND NOT EXISTS (
                 SELECT 1 FROM edition borrowed_edition
                 INNER JOIN `copy` borrowed_copy ON borrowed_copy.edition_id = borrowed_edition.id
                 INNER JOIN loan l ON l.copy_id = borrowed_copy.id
                 WHERE borrowed_edition.work_id = w.id
             )
             ORDER BY w.title ASC, w.id ASC
             LIMIT '.self::TOP_DOCUMENT_LIMIT,
            $parameters,
        )->fetchAllAssociative();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
        ], $rows);
    }

    private function countNeverBorrowedDocuments(?int $branchId): int
    {
        $branchPredicate = $branchId === null ? '' : ' AND branch_copy.branch_id = :branchId';
        $parameters = $branchId === null ? [] : ['branchId' => $branchId];

        return $this->count(
            'SELECT COUNT(*)
             FROM `work` w
             WHERE EXISTS (
                 SELECT 1 FROM edition e
                 INNER JOIN `copy` branch_copy ON branch_copy.edition_id = e.id
                 WHERE e.work_id = w.id'.$branchPredicate.'
             )
             AND NOT EXISTS (
                 SELECT 1 FROM edition borrowed_edition
                 INNER JOIN `copy` borrowed_copy ON borrowed_copy.edition_id = borrowed_edition.id
                 INNER JOIN loan l ON l.copy_id = borrowed_copy.id
                 WHERE borrowed_edition.work_id = w.id
             )',
            $parameters,
        );
    }

    /**
     * @return list<array{month: string, label: string, loan_count: int}>
     */
    private function findMonthlyActivity(
        \DateTimeImmutable $start,
        \DateTimeImmutable $endExclusive,
        \DateTimeImmutable $startDate,
        \DateTimeImmutable $endDate,
        ?int $branchId,
    ): array {
        $branchPredicate = $branchId === null ? '' : ' AND c.branch_id = :branchId';
        $parameters = [
            'startDate' => $start->format('Y-m-d H:i:s'),
            'endDate' => $endExclusive->format('Y-m-d H:i:s'),
        ];
        if ($branchId !== null) {
            $parameters['branchId'] = $branchId;
        }
        $rows = $this->connection->executeQuery(
            "SELECT DATE_FORMAT(l.borrowed_at, '%Y-%m') AS month, COUNT(*) AS loan_count
             FROM loan l
             INNER JOIN `copy` c ON c.id = l.copy_id
             WHERE l.borrowed_at >= :startDate AND l.borrowed_at < :endDate".$branchPredicate.'
             GROUP BY DATE_FORMAT(l.borrowed_at, \'%Y-%m\')
             ORDER BY month ASC',
            $parameters,
        )->fetchAllKeyValue();
        $countsByMonth = array_map('intval', $rows);
        $months = [];
        $monthLabels = [
            1 => 'janv.',
            2 => 'févr.',
            3 => 'mars',
            4 => 'avr.',
            5 => 'mai',
            6 => 'juin',
            7 => 'juil.',
            8 => 'août',
            9 => 'sept.',
            10 => 'oct.',
            11 => 'nov.',
            12 => 'déc.',
        ];
        $cursor = $startDate->modify('first day of this month')->setTime(0, 0);
        $lastMonth = $endDate->modify('first day of this month')->setTime(0, 0);

        while ($cursor <= $lastMonth) {
            $month = $cursor->format('Y-m');
            $months[] = [
                'month' => $month,
                'label' => $monthLabels[(int) $cursor->format('n')].' '.$cursor->format('Y'),
                'loan_count' => $countsByMonth[$month] ?? 0,
            ];
            $cursor = $cursor->modify('+1 month');
        }

        return $months;
    }

    /**
     * @return list<array{format: string, label: string, loan_count: int}>
     */
    private function findLoansByFormat(
        \DateTimeImmutable $start,
        \DateTimeImmutable $endExclusive,
        ?int $branchId,
    ): array {
        $branchPredicate = $branchId === null ? '' : ' AND c.branch_id = :branchId';
        $parameters = [
            'startDate' => $start->format('Y-m-d H:i:s'),
            'endDate' => $endExclusive->format('Y-m-d H:i:s'),
        ];
        if ($branchId !== null) {
            $parameters['branchId'] = $branchId;
        }
        $rows = $this->connection->executeQuery(
            'SELECT e.format, COUNT(*) AS loan_count
             FROM loan l
             INNER JOIN `copy` c ON c.id = l.copy_id
             INNER JOIN edition e ON e.id = c.edition_id
             WHERE l.borrowed_at >= :startDate AND l.borrowed_at < :endDate'.$branchPredicate.'
             GROUP BY e.format
             ORDER BY loan_count DESC, e.format ASC',
            $parameters,
        )->fetchAllAssociative();

        $labels = [
            EditionFormat::BOOK->value => 'Livre',
            EditionFormat::COMIC->value => 'Bande dessinée',
            EditionFormat::DVD->value => 'DVD',
        ];

        return array_map(static fn (array $row): array => [
            'format' => (string) $row['format'],
            'label' => $labels[$row['format']] ?? (string) $row['format'],
            'loan_count' => (int) $row['loan_count'],
        ], $rows);
    }
}
