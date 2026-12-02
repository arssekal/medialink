<?php

namespace App\Service\OpenLibrary;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Entity\WorkAuthor;
use App\Enum\EditionFormat;
use App\Repository\ContributorRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkAuthorRepository;
use App\Repository\WorkRepository;
use Doctrine\ORM\EntityManagerInterface;

final class OpenLibraryImportService
{
    private const IMPORTABLE_FIELDS = [
        'work.title',
        'work.authors',
        'edition.publisher',
        'edition.publicationYear',
        'edition.coverUrl',
    ];

    public function __construct(
        private readonly OpenLibraryClient $client,
        private readonly EditionRepository $editionRepository,
        private readonly WorkRepository $workRepository,
        private readonly ContributorRepository $contributorRepository,
        private readonly WorkAuthorRepository $workAuthorRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return array<string, mixed> */
    public function preview(string $input): array
    {
        $normalized = Isbn::normalize($input);
        if ($normalized === null) {
            return [
                'input' => $input,
                'status' => 'invalid_isbn',
                'message' => 'ISBN-10 ou ISBN-13 invalide (chiffre de contrôle incorrect).',
            ];
        }

        $result = $this->client->lookupMany([$normalized])[$normalized]
            ?? ['status' => 'network_error', 'message' => 'Aucun résultat de requête reçu.'];

        return $this->buildPreview($input, $normalized, $result);
    }

    /**
     * @param list<string> $inputs
     *
     * @return list<array<string, mixed>>
     */
    public function previewBatch(array $inputs): array
    {
        $entries = [];
        $normalizedIsbns = [];
        $seen = [];

        foreach ($inputs as $input) {
            $input = trim($input);
            $normalized = Isbn::normalize($input);
            if ($normalized === null) {
                $entries[] = [
                    'preview' => ['input' => $input, 'status' => 'invalid_isbn', 'message' => 'ISBN-10 ou ISBN-13 invalide (chiffre de contrôle incorrect).'],
                ];
                continue;
            }
            if (isset($seen[$normalized])) {
                $entries[] = [
                    'preview' => ['input' => $input, 'isbn' => $normalized, 'status' => 'duplicate_in_batch', 'message' => 'Cet ISBN est déjà présent dans ce lot.'],
                ];
                continue;
            }

            $seen[$normalized] = true;
            $normalizedIsbns[] = $normalized;
            $entries[] = ['input' => $input, 'isbn' => $normalized];
        }

        $lookups = $this->client->lookupMany($normalizedIsbns);
        foreach ($entries as &$entry) {
            if (isset($entry['preview'])) {
                continue;
            }

            $result = $lookups[$entry['isbn']]
                ?? ['status' => 'network_error', 'message' => 'Aucun résultat de requête reçu.'];
            $entry['preview'] = $this->buildPreview($entry['input'], $entry['isbn'], $result);
        }
        unset($entry);

        return array_column($entries, 'preview');
    }

    /**
     * Apply only explicitly selected metadata fields. For a new ISBN, the
     * caller must also explicitly choose an existing work or create a new one.
     *
     * @param list<string> $selectedFields
     */
    public function apply(
        string $input,
        array $selectedFields,
        ?int $existingWorkId = null,
        bool $createNewWork = false,
    ): Edition {
        $preview = $this->preview($input);
        if ($preview['status'] !== 'found') {
            throw new \DomainException((string) ($preview['message'] ?? 'Les métadonnées ne sont pas disponibles.'));
        }

        $metadata = $preview['metadata'];
        $selectedFields = array_values(array_intersect(self::IMPORTABLE_FIELDS, array_unique($selectedFields)));
        $existingEdition = $preview['existing_edition'];
        $selectedWork = null;

        if ($existingEdition === null) {
            if (($existingWorkId === null) === !$createNewWork) {
                throw new \DomainException('Choisissez explicitement une œuvre existante ou la création d’une nouvelle œuvre.');
            }

            if ($existingWorkId !== null) {
                foreach ($preview['candidate_works'] as $candidate) {
                    if ($candidate->getId() === $existingWorkId) {
                        $selectedWork = $candidate;
                        break;
                    }
                }
                if ($selectedWork === null) {
                    throw new \DomainException('L’œuvre sélectionnée ne correspond pas au titre proposé. Rechargez l’aperçu.');
                }
            } elseif (!in_array('work.title', $selectedFields, true)) {
                throw new \DomainException('Confirmez l’import du titre avant de créer une œuvre.');
            }
        }

        return $this->entityManager->wrapInTransaction(function () use (
            $preview,
            $metadata,
            $selectedFields,
            $existingEdition,
            $selectedWork,
        ): Edition {
            $currentEdition = $this->findEditionForIsbn((string) $preview['isbn']);
            if ($existingEdition === null && $currentEdition !== null) {
                throw new \DomainException('Cette édition a été ajoutée entre l’aperçu et la confirmation. Rechargez l’aperçu.');
            }
            if ($existingEdition !== null && $currentEdition === null) {
                throw new \DomainException('L’édition a été modifiée entre l’aperçu et la confirmation. Rechargez l’aperçu.');
            }

            if ($currentEdition !== null) {
                $this->applyToExistingEdition($currentEdition, $metadata, $selectedFields);
                $this->entityManager->flush();

                return $currentEdition;
            }

            if ($selectedWork !== null) {
                $work = $selectedWork;
            } else {
                $work = new Work($metadata['title']);
                $this->entityManager->persist($work);
                $this->entityManager->flush();
            }

            if (in_array('work.title', $selectedFields, true) && $selectedWork !== null) {
                $work->setTitle($metadata['title']);
            }

            $edition = new Edition($work, EditionFormat::BOOK);
            $edition->setIsbn((string) $preview['isbn']);
            $this->applyEditionFields($edition, $metadata, $selectedFields);
            $this->entityManager->persist($edition);

            if (in_array('work.authors', $selectedFields, true)) {
                $this->addMissingAuthors($work, $metadata['authors']);
            }

            $this->entityManager->flush();

            return $edition;
        });
    }

    /**
     * @param array{status: string, metadata?: array<string, mixed>, message?: string} $result
     *
     * @return array<string, mixed>
     */
    private function buildPreview(string $input, string $isbn, array $result): array
    {
        if ($result['status'] !== 'found') {
            return [
                'input' => $input,
                'isbn' => $isbn,
                'status' => $result['status'],
                'message' => $result['message'] ?? 'Aucune donnée exploitable.',
            ];
        }

        $metadata = $result['metadata'];
        $edition = $this->findEditionForIsbn($isbn);
        $candidateWorks = $edition === null ? $this->workRepository->findExactTitle($metadata['title']) : [];
        $localWork = $edition?->getWork();
        $localAuthors = $localWork === null
            ? []
            : array_map(
                static fn (WorkAuthor $author): string => $author->getContributor()->getDisplayName(),
                $localWork->getAuthors()->toArray(),
            );
        usort($localAuthors, 'strnatcasecmp');

        $comparison = [
            [
                'key' => 'work.title',
                'label' => 'Titre de l’œuvre',
                'local' => $localWork?->getTitle(),
                'external' => $metadata['title'],
                'updatable' => true,
            ],
            [
                'key' => 'work.authors',
                'label' => 'Auteurs',
                'local' => $localAuthors === [] ? null : implode(', ', $localAuthors),
                'external' => $metadata['authors'] === [] ? null : implode(', ', $metadata['authors']),
                'updatable' => $metadata['authors'] !== [],
                'add_only' => true,
            ],
            [
                'key' => 'edition.publisher',
                'label' => 'Éditeur',
                'local' => $edition?->getPublisher(),
                'external' => $metadata['publisher'],
                'updatable' => $metadata['publisher'] !== null,
            ],
            [
                'key' => 'edition.publicationYear',
                'label' => 'Année de publication',
                'local' => $edition?->getPublicationYear(),
                'external' => $metadata['publication_year'],
                'updatable' => $metadata['publication_year'] !== null,
            ],
            [
                'key' => 'edition.coverUrl',
                'label' => 'Couverture',
                'local' => $edition?->getCoverUrl(),
                'external' => $metadata['cover_url'],
                'updatable' => $metadata['cover_url'] !== null,
            ],
        ];
        foreach ($comparison as &$field) {
            $field['changed'] = $field['local'] !== $field['external'];
            $field['default_selected'] = false;
        }
        unset($field);

        return [
            'input' => $input,
            'isbn' => $isbn,
            'status' => 'found',
            'metadata' => $metadata,
            'existing_edition' => $edition,
            'candidate_works' => $candidateWorks,
            'comparison' => $comparison,
        ];
    }

    /** @param array<string, mixed> $metadata */
    private function findEditionForIsbn(string $isbn13): ?Edition
    {
        $aliases = [$isbn13];
        $isbn10 = Isbn::isbn10FromIsbn13($isbn13);
        if ($isbn10 !== null) {
            $aliases[] = $isbn10;
        }

        return $this->editionRepository->findOneByIsbnAliases($aliases);
    }

    /**
     * @param array{title: string, authors: list<string>, publisher: ?string, publication_year: ?int, cover_url: ?string} $metadata
     * @param list<string> $selectedFields
     */
    private function applyToExistingEdition(Edition $edition, array $metadata, array $selectedFields): void
    {
        if (in_array('work.title', $selectedFields, true)) {
            $edition->getWork()->setTitle($metadata['title']);
        }
        $this->applyEditionFields($edition, $metadata, $selectedFields);
        if (in_array('work.authors', $selectedFields, true)) {
            $this->addMissingAuthors($edition->getWork(), $metadata['authors']);
        }
    }

    /**
     * @param array{title: string, authors: list<string>, publisher: ?string, publication_year: ?int, cover_url: ?string} $metadata
     * @param list<string> $selectedFields
     */
    private function applyEditionFields(Edition $edition, array $metadata, array $selectedFields): void
    {
        if (in_array('edition.publisher', $selectedFields, true) && $metadata['publisher'] !== null) {
            $edition->setPublisher($metadata['publisher']);
        }
        if (in_array('edition.publicationYear', $selectedFields, true) && $metadata['publication_year'] !== null) {
            $edition->setPublicationYear($metadata['publication_year']);
        }
        if (in_array('edition.coverUrl', $selectedFields, true) && $metadata['cover_url'] !== null) {
            $edition->setCoverUrl($metadata['cover_url']);
        }
    }

    /** @param list<string> $authorNames */
    private function addMissingAuthors(Work $work, array $authorNames): void
    {
        $displayOrder = count($work->getAuthors());
        foreach ($authorNames as $authorName) {
            $contributor = $this->contributorRepository->findOneByNormalizedDisplayName($authorName);
            if ($contributor === null) {
                $contributor = new Contributor($authorName);
                $this->entityManager->persist($contributor);
            }
            if ($this->workAuthorRepository->findOneBy(['work' => $work, 'contributor' => $contributor]) !== null) {
                continue;
            }

            $this->entityManager->persist(new WorkAuthor($work, $contributor, $displayOrder++));
        }
    }
}
