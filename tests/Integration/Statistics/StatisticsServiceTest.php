<?php

namespace App\Tests\Integration\Statistics;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Work;
use App\Enum\EditionFormat;
use App\Service\StatisticsService;
use App\Tests\Integration\Circulation\AbstractCirculationTestCase;

final class StatisticsServiceTest extends AbstractCirculationTestCase
{
    public function testStatisticsAggregateLoansRotationFormatsAndNeverBorrowedWorks(): void
    {
        $scenario = $this->createScenario(copyCount: 2);
        $copies = $scenario['copies'];
        $members = $scenario['members'];
        $branch = $scenario['branch'];

        $januaryBookLoan = $this->createLoan($copies[0], $members[0], '2026-01-10', '2026-01-24');
        $januaryBookLoan->return(new \DateTimeImmutable('2026-01-25'));
        $februaryBookLoan = $this->createLoan($copies[0], $members[1], '2026-02-12', '2026-02-26');
        $februaryBookLoan->return(new \DateTimeImmutable('2026-02-28'));
        $overdueBookLoan = $this->createLoan($copies[1], $members[2], '2026-02-10', '2026-02-24');

        $comicWork = new Work('Statistics comic '.$scenario['token']);
        $comicEdition = new Edition($comicWork, EditionFormat::COMIC);
        $comicCopy = new Copy($comicEdition, $branch, 'ST-COMIC-'.$scenario['token']);
        $comicLoan = $this->createLoan($comicCopy, $members[0], '2026-01-20', '2026-02-03');
        $comicLoan->return(new \DateTimeImmutable('2026-02-02'));

        $neverBorrowedWork = new Work('Never borrowed '.$scenario['token']);
        $neverBorrowedEdition = new Edition($neverBorrowedWork, EditionFormat::DVD);
        $neverBorrowedCopy = new Copy($neverBorrowedEdition, $branch, 'ST-NEVER-'.$scenario['token']);

        foreach ([$comicWork, $comicEdition, $comicCopy, $neverBorrowedWork, $neverBorrowedEdition, $neverBorrowedCopy] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $statistics = static::getContainer()->get(StatisticsService::class)->getDashboardStatistics(
            new \DateTimeImmutable('2026-01-01'),
            new \DateTimeImmutable('2026-02-28'),
            $branch->getId(),
            new \DateTimeImmutable('2026-12-01'),
        );

        self::assertSame(4, $statistics['inventory_count']);
        self::assertSame(3, $statistics['member_count']);
        self::assertSame(1, $statistics['active_loan_count']);
        self::assertSame(1, $statistics['overdue_loan_count']);
        self::assertSame(4, $statistics['period_loan_count']);
        self::assertSame(1.0, $statistics['rotation_rate']);
        self::assertSame('Test work '.$scenario['token'], $statistics['top_documents'][0]['title']);
        self::assertSame(3, $statistics['top_documents'][0]['loan_count']);
        self::assertSame(1, $statistics['never_borrowed_count']);
        self::assertSame('Never borrowed '.$scenario['token'], $statistics['never_borrowed_documents'][0]['title']);
        self::assertSame([
            ['month' => '2026-01', 'label' => 'janv. 2026', 'loan_count' => 2],
            ['month' => '2026-02', 'label' => 'févr. 2026', 'loan_count' => 2],
        ], $statistics['monthly_activity']);
        self::assertSame([
            ['format' => EditionFormat::BOOK->value, 'label' => 'Livre', 'loan_count' => 3],
            ['format' => EditionFormat::COMIC->value, 'label' => 'Bande dessinée', 'loan_count' => 1],
        ], $statistics['loans_by_format']);
    }

    public function testDateRangeAndBranchFilterRestrictHistoricalAggregates(): void
    {
        $scenario = $this->createScenario(copyCount: 1);
        $loan = $this->createLoan($scenario['copies'][0], $scenario['members'][0], '2026-01-10', '2026-01-24');
        $loan->return(new \DateTimeImmutable('2026-01-20'));
        $this->entityManager->flush();

        $statistics = static::getContainer()->get(StatisticsService::class)->getDashboardStatistics(
            new \DateTimeImmutable('2026-02-01'),
            new \DateTimeImmutable('2026-02-28'),
            $scenario['branch']->getId(),
        );

        self::assertSame(0, $statistics['period_loan_count']);
        self::assertSame(0.0, $statistics['rotation_rate']);
        self::assertSame([], $statistics['top_documents']);
        self::assertSame(0, $statistics['never_borrowed_count']);
        self::assertSame(0, $statistics['monthly_activity'][0]['loan_count']);

        $emptyBranch = new \App\Entity\Branch('EMPTY'.$scenario['token'], 'Empty '.$scenario['token'], '3 Empty Street');
        $this->entityManager->persist($emptyBranch);
        $this->entityManager->flush();
        $empty = static::getContainer()->get(StatisticsService::class)->getDashboardStatistics(
            new \DateTimeImmutable('2026-01-01'),
            new \DateTimeImmutable('2026-02-28'),
            $emptyBranch->getId(),
        );

        self::assertSame(0, $empty['inventory_count']);
        self::assertSame(0.0, $empty['rotation_rate']);
        self::assertSame([], $empty['top_documents']);
        self::assertSame([], $empty['never_borrowed_documents']);
        self::assertSame(0, $empty['never_borrowed_count']);
        self::assertSame([], $empty['loans_by_format']);
        self::assertSame([0, 0], array_column($empty['monthly_activity'], 'loan_count'));
    }

    private function createLoan(
        Copy $copy,
        \App\Entity\MemberProfile $member,
        string $borrowedAt,
        string $dueAt,
    ): Loan {
        $loan = new Loan(
            $copy,
            $member,
            new \DateTimeImmutable($borrowedAt),
            new \DateTimeImmutable($dueAt),
        );
        $this->entityManager->persist($loan);

        return $loan;
    }
}
