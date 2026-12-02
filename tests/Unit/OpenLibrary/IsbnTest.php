<?php

namespace App\Tests\Unit\OpenLibrary;

use App\Service\OpenLibrary\Isbn;
use PHPUnit\Framework\TestCase;

final class IsbnTest extends TestCase
{
    public function testValidIsbn10AndIsbn13NormalizeToSameIsbn13(): void
    {
        self::assertSame('9780306406157', Isbn::normalize('0-306-40615-2'));
        self::assertSame('9780306406157', Isbn::normalize('978 0 306 40615 7'));
        self::assertSame('0306406152', Isbn::isbn10FromIsbn13('9780306406157'));
    }

    public function testInvalidChecksumIsRejectedAnd979Isbn13IsAccepted(): void
    {
        self::assertNull(Isbn::normalize('0-306-40615-3'));
        self::assertSame('9791234567896', Isbn::normalize('9791234567896'));
        self::assertNull(Isbn::isbn10FromIsbn13('9791098765432'));
    }

    public function testIsbn10EndingInXIsSupported(): void
    {
        self::assertSame('9780804429573', Isbn::normalize('0-8044-2957-X'));
    }
}
