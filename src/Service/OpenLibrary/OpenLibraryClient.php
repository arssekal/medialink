<?php

namespace App\Service\OpenLibrary;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenLibraryClient
{
    private const CACHE_TTL_SECONDS = 86400;
    private const ISBN_BATCH_SIZE = 20;
    private const REQUEST_INTERVAL_MICROSECONDS = 1000000;

    private static ?int $lastRequestNanoseconds = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheItemPoolInterface $cache,
        private readonly string $contactEmail,
        private readonly int $requestIntervalMicroseconds = self::REQUEST_INTERVAL_MICROSECONDS,
    ) {
    }

    /**
     * @param list<string> $isbns Normalized, checksum-valid ISBN-13 values
     *
     * @return array<string, array{status: string, metadata?: array<string, mixed>, message?: string}>
     */
    public function lookupMany(array $isbns): array
    {
        $isbns = array_values(array_unique($isbns));
        $results = [];
        $missing = [];

        if (filter_var($this->contactEmail, FILTER_VALIDATE_EMAIL) === false) {
            foreach ($isbns as $isbn) {
                $results[$isbn] = [
                    'status' => 'configuration_error',
                    'message' => 'Configurez une adresse de contact valide dans OPEN_LIBRARY_CONTACT_EMAIL avant d’utiliser Open Library.',
                ];
            }

            return $results;
        }

        foreach ($isbns as $isbn) {
            $cacheItem = $this->cache->getItem($this->cacheKey($isbn));
            if ($cacheItem->isHit()) {
                $cached = $cacheItem->get();
                $results[$isbn] = $cached === null
                    ? ['status' => 'not_found', 'message' => 'Open Library ne connaît pas cet ISBN.']
                    : ['status' => 'found', 'metadata' => $cached];
            } else {
                $missing[] = $isbn;
            }
        }

        foreach (array_chunk($missing, self::ISBN_BATCH_SIZE) as $batch) {
            $this->respectRateLimit();

            try {
                $response = $this->httpClient->request('GET', 'https://openlibrary.org/api/books', [
                    'query' => [
                        'bibkeys' => implode(',', array_map(static fn (string $isbn): string => 'ISBN:'.$isbn, $batch)),
                        'jscmd' => 'data',
                        'format' => 'json',
                    ],
                    'headers' => [
                        'User-Agent' => sprintf('MediaLink/1.0 (%s)', $this->contactEmail),
                    ],
                    'timeout' => 8,
                    'max_redirects' => 2,
                ]);
                $statusCode = $response->getStatusCode();
                if ($statusCode === 429) {
                    $this->setErrorForBatch($results, $batch, 'rate_limited', 'Open Library a limité les requêtes. Réessayez plus tard.');
                    continue;
                }
                if ($statusCode < 200 || $statusCode >= 300) {
                    $this->setErrorForBatch($results, $batch, 'http_error', sprintf('Open Library a répondu avec le code HTTP %d.', $statusCode));
                    continue;
                }

                try {
                    $payload = json_decode($response->getContent(false), true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    $this->setErrorForBatch($results, $batch, 'invalid_response', 'Open Library a renvoyé une réponse JSON invalide.');
                    continue;
                }

                if (!is_array($payload)) {
                    $this->setErrorForBatch($results, $batch, 'invalid_response', 'La réponse Open Library n’a pas le format attendu.');
                    continue;
                }

                foreach ($batch as $isbn) {
                    $bibKey = 'ISBN:'.$isbn;
                    $book = $payload[$bibKey] ?? null;
                    if (!is_array($book)) {
                        $results[$isbn] = ['status' => 'not_found', 'message' => 'Open Library ne connaît pas cet ISBN.'];
                        $this->saveCachedResult($isbn, null);
                        continue;
                    }

                    $metadata = $this->mapMetadata($book);
                    if ($metadata === null) {
                        $results[$isbn] = ['status' => 'missing_title', 'message' => 'La réponse ne contient pas de titre exploitable.'];
                        continue;
                    }

                    $results[$isbn] = ['status' => 'found', 'metadata' => $metadata];
                    $this->saveCachedResult($isbn, $metadata);
                }
            } catch (TimeoutExceptionInterface) {
                $this->setErrorForBatch($results, $batch, 'timeout', 'La requête Open Library a dépassé le délai autorisé.');
            } catch (TransportExceptionInterface) {
                $this->setErrorForBatch($results, $batch, 'network_error', 'Open Library est temporairement inaccessible.');
            }
        }

        return $results;
    }

    /** @param array<string, mixed> $book
     *  @return array{title: string, authors: list<string>, publisher: ?string, publication_year: ?int, cover_url: ?string}|null
     */
    private function mapMetadata(array $book): ?array
    {
        $title = $this->stringValue($book['title'] ?? null, 255);
        if ($title === null) {
            return null;
        }

        $authors = [];
        foreach (is_array($book['authors'] ?? null) ? $book['authors'] : [] as $author) {
            $name = is_array($author) ? $this->stringValue($author['name'] ?? null, 180) : null;
            if ($name !== null && !in_array(mb_strtolower($name), array_map('mb_strtolower', $authors), true)) {
                $authors[] = $name;
            }
        }

        $publisher = null;
        foreach (is_array($book['publishers'] ?? null) ? $book['publishers'] : [] as $candidate) {
            $publisher = $this->stringValue(is_array($candidate) ? ($candidate['name'] ?? null) : null, 180);
            if ($publisher !== null) {
                break;
            }
        }

        $publicationYear = null;
        $publishDate = $this->stringValue($book['publish_date'] ?? null, 80);
        if ($publishDate !== null && preg_match('/\b([1-9]\d{3})\b/', $publishDate, $matches) === 1) {
            $publicationYear = (int) $matches[1];
        }

        $coverUrl = null;
        $cover = is_array($book['cover'] ?? null) ? $book['cover'] : [];
        foreach (['large', 'medium', 'small'] as $size) {
            $candidate = $this->stringValue($cover[$size] ?? null, 500);
            if ($candidate !== null && str_starts_with($candidate, 'https://')) {
                $coverUrl = $candidate;
                break;
            }
        }

        return [
            'title' => $title,
            'authors' => $authors,
            'publisher' => $publisher,
            'publication_year' => $publicationYear,
            'cover_url' => $coverUrl,
        ];
    }

    private function stringValue(mixed $value, int $maxLength): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }

    private function cacheKey(string $isbn): string
    {
        return 'open_library_isbn_'.hash('sha256', $isbn);
    }

    /** @param array<string, array{status: string, metadata?: array<string, mixed>, message?: string}> $results
     *  @param list<string> $batch
     */
    private function setErrorForBatch(array &$results, array $batch, string $status, string $message): void
    {
        foreach ($batch as $isbn) {
            $results[$isbn] = ['status' => $status, 'message' => $message];
        }
    }

    /** @param array<string, mixed>|null $value */
    private function saveCachedResult(string $isbn, ?array $value): void
    {
        $item = $this->cache->getItem($this->cacheKey($isbn));
        $item->set($value);
        $item->expiresAfter(self::CACHE_TTL_SECONDS);
        $this->cache->save($item);
    }

    private function respectRateLimit(): void
    {
        if ($this->requestIntervalMicroseconds <= 0) {
            return;
        }

        $now = hrtime(true);
        if (self::$lastRequestNanoseconds !== null) {
            $elapsedMicroseconds = intdiv($now - self::$lastRequestNanoseconds, 1000);
            if ($elapsedMicroseconds < $this->requestIntervalMicroseconds) {
                usleep($this->requestIntervalMicroseconds - $elapsedMicroseconds);
            }
        }

        self::$lastRequestNanoseconds = hrtime(true);
    }
}
