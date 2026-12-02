<?php

namespace App\Tests\Integration\OpenLibrary;

use App\Entity\Edition;
use App\Entity\Work;
use App\Enum\EditionFormat;
use App\Service\OpenLibrary\OpenLibraryImportService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenLibraryImportServiceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private string|false $previousContactEmail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousContactEmail = getenv('OPEN_LIBRARY_CONTACT_EMAIL');
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        while ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }
        if ($this->previousContactEmail === false) {
            putenv('OPEN_LIBRARY_CONTACT_EMAIL');
            unset($_ENV['OPEN_LIBRARY_CONTACT_EMAIL'], $_SERVER['OPEN_LIBRARY_CONTACT_EMAIL']);
        } else {
            putenv('OPEN_LIBRARY_CONTACT_EMAIL='.$this->previousContactEmail);
            $_ENV['OPEN_LIBRARY_CONTACT_EMAIL'] = $this->previousContactEmail;
            $_SERVER['OPEN_LIBRARY_CONTACT_EMAIL'] = $this->previousContactEmail;
        }

        parent::tearDown();
    }

    public function testNewEditionRequiresExplicitTitleSelectionAndDoesNotCreateCopies(): void
    {
        $this->configureMockOpenLibraryClient();
        $service = static::getContainer()->get(OpenLibraryImportService::class);

        try {
            $service->apply('0-306-40615-2', ['edition.publisher'], null, true);
            self::fail('Creating a work without explicitly selecting its title must fail.');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('Confirmez l’import du titre', $exception->getMessage());
        }

        $edition = $service->apply('0-306-40615-2', [
            'work.title',
            'work.authors',
            'edition.publisher',
            'edition.publicationYear',
        ], null, true);

        self::assertSame('The Example', $edition->getWork()->getTitle());
        self::assertSame('Example Press', $edition->getPublisher());
        self::assertSame(2001, $edition->getPublicationYear());
        self::assertSame(EditionFormat::BOOK, $edition->getFormat());
        self::assertCount(0, $edition->getCopies());
        self::assertCount(1, $edition->getWork()->getAuthors());
    }

    public function testExistingEditionChangesOnlySelectedMetadata(): void
    {
        $work = new Work('Locally curated title');
        $edition = new Edition($work, EditionFormat::BOOK);
        $edition->setIsbn('9780306406157');
        $edition->setPublisher('Local Publisher');
        $this->entityManager->persist($work);
        $this->entityManager->persist($edition);
        $this->entityManager->flush();

        $this->configureMockOpenLibraryClient();
        $service = static::getContainer()->get(OpenLibraryImportService::class);
        $updated = $service->apply('9780306406157', ['edition.publisher']);

        self::assertSame('Locally curated title', $updated->getWork()->getTitle());
        self::assertSame('Example Press', $updated->getPublisher());
        self::assertNull($updated->getPublicationYear());
    }

    public function testBatchPreviewPreservesInputOrderAndIdentifiesDuplicates(): void
    {
        $this->configureMockOpenLibraryClient();
        $service = static::getContainer()->get(OpenLibraryImportService::class);

        $results = $service->previewBatch([
            'not-an-isbn',
            '0-306-40615-2',
            '9780306406157',
        ]);

        self::assertSame(['invalid_isbn', 'found', 'duplicate_in_batch'], array_column($results, 'status'));
        self::assertSame('not-an-isbn', $results[0]['input']);
    }

    public function testIsbn13PreviewFindsEditionStoredWithIsbn10(): void
    {
        $work = new Work('Existing work');
        $edition = new Edition($work, EditionFormat::BOOK);
        $edition->setIsbn('0306406152');
        $this->entityManager->persist($work);
        $this->entityManager->persist($edition);
        $this->entityManager->flush();

        $this->configureMockOpenLibraryClient();
        $service = static::getContainer()->get(OpenLibraryImportService::class);
        $preview = $service->preview('9780306406157');

        self::assertSame('found', $preview['status']);
        self::assertSame($edition, $preview['existing_edition']);
        self::assertSame($edition, $service->apply('9780306406157', ['edition.publisher']));
        self::assertCount(1, $this->entityManager->getRepository(Edition::class)->findAll());
    }

    public function testNewEditionCanBeExplicitlyAssociatedWithoutOverwritingExistingWorkTitle(): void
    {
        $work = new Work('The Example');
        $this->entityManager->persist($work);
        $this->entityManager->flush();

        $this->configureMockOpenLibraryClient();
        $edition = static::getContainer()->get(OpenLibraryImportService::class)->apply(
            '9780306406157',
            ['edition.publisher'],
            $work->getId(),
        );

        self::assertSame($work, $edition->getWork());
        self::assertSame('The Example', $work->getTitle());
        self::assertSame('Example Press', $edition->getPublisher());
    }

    private function configureMockOpenLibraryClient(): void
    {
        putenv('OPEN_LIBRARY_CONTACT_EMAIL=tests@example.test');
        $_ENV['OPEN_LIBRARY_CONTACT_EMAIL'] = 'tests@example.test';
        $_SERVER['OPEN_LIBRARY_CONTACT_EMAIL'] = 'tests@example.test';

        static::getContainer()->set(HttpClientInterface::class, new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
            'ISBN:9780306406157' => [
                'title' => 'The Example',
                'authors' => [['name' => 'Writer One']],
                'publishers' => [['name' => 'Example Press']],
                'publish_date' => '2001',
            ],
        ], JSON_THROW_ON_ERROR))));
        static::getContainer()->set(CacheItemPoolInterface::class, new ArrayAdapter());
    }
}
