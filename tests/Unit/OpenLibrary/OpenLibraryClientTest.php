<?php

namespace App\Tests\Unit\OpenLibrary;

use App\Service\OpenLibrary\OpenLibraryClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\Exception\TimeoutException;

final class OpenLibraryClientTest extends TestCase
{
    public function testBatchedLookupMapsMetadataAndCachesResults(): void
    {
        $calls = 0;
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls): MockResponse {
            ++$calls;
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            self::assertSame('GET', $method);
            self::assertSame('ISBN:9780306406157,ISBN:9780140328721', $query['bibkeys']);
            self::assertSame('data', $query['jscmd']);
            self::assertStringContainsString('MediaLink/1.0 (bibliotheque@example.test)', implode("\n", $options['headers']));

            return new MockResponse(json_encode([
                'ISBN:9780306406157' => [
                    'title' => '  Example book  ',
                    'authors' => [['name' => 'Writer One'], ['name' => 'writer one']],
                    'publishers' => [['name' => 'Example Press']],
                    'publish_date' => 'March 2001',
                    'cover' => ['large' => 'https://covers.example.test/book.jpg'],
                ],
            ], JSON_THROW_ON_ERROR));
        });
        $client = new OpenLibraryClient($httpClient, new ArrayAdapter(), 'bibliotheque@example.test', 0);

        $results = $client->lookupMany(['9780306406157', '9780140328721']);
        self::assertSame('found', $results['9780306406157']['status']);
        self::assertSame([
            'title' => 'Example book',
            'authors' => ['Writer One'],
            'publisher' => 'Example Press',
            'publication_year' => 2001,
            'cover_url' => 'https://covers.example.test/book.jpg',
        ], $results['9780306406157']['metadata']);
        self::assertSame('not_found', $results['9780140328721']['status']);

        $client->lookupMany(['9780306406157', '9780140328721']);
        self::assertSame(1, $calls);
    }

    public function testRateLimitAndHttpErrorsAreReportedPerIsbn(): void
    {
        $responses = [
            new MockResponse('', ['http_code' => 429]),
            new MockResponse('', ['http_code' => 503]),
        ];
        $client = new OpenLibraryClient(
            new MockHttpClient(static function () use (&$responses): MockResponse {
                return array_shift($responses);
            }),
            new ArrayAdapter(),
            'bibliotheque@example.test',
            0,
        );

        $rateLimited = $client->lookupMany(['9780306406157']);
        $httpError = $client->lookupMany(['9780140328721']);
        self::assertSame('rate_limited', $rateLimited['9780306406157']['status']);
        self::assertSame('http_error', $httpError['9780140328721']['status']);
    }

    public function testResponseWithoutUsableTitleIsNotImported(): void
    {
        $client = new OpenLibraryClient(
            new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
                'ISBN:9780306406157' => ['authors' => [['name' => 'Writer']]],
            ], JSON_THROW_ON_ERROR))),
            new ArrayAdapter(),
            'bibliotheque@example.test',
            0,
        );

        $result = $client->lookupMany(['9780306406157']);
        self::assertSame('missing_title', $result['9780306406157']['status']);
    }

    public function testTimeoutIsReportedForEveryIsbnInTheRequest(): void
    {
        $client = new OpenLibraryClient(
            new MockHttpClient(static function (): never {
                throw new TimeoutException();
            }),
            new ArrayAdapter(),
            'bibliotheque@example.test',
            0,
        );

        $results = $client->lookupMany(['9780306406157', '9780140328721']);
        self::assertSame('timeout', $results['9780306406157']['status']);
        self::assertSame('timeout', $results['9780140328721']['status']);
    }

    public function testInvalidContactEmailPreventsExternalRequest(): void
    {
        $httpClient = new MockHttpClient(static function (): never {
            self::fail('An invalid contact email must not send an API request.');
        });
        $client = new OpenLibraryClient($httpClient, new ArrayAdapter(), '', 0);

        $results = $client->lookupMany(['9780306406157']);
        self::assertSame('configuration_error', $results['9780306406157']['status']);
    }
}
