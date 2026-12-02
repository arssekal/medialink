<?php

namespace App\Service\OpenLibrary;

final class Isbn
{
    public static function normalize(string $input): ?string
    {
        $isbn = preg_replace('/[\s-]+/u', '', trim($input));
        if (!is_string($isbn)) {
            return null;
        }

        $isbn = strtoupper($isbn);
        if (preg_match('/^\d{13}$/', $isbn) === 1) {
            if (!str_starts_with($isbn, '978') && !str_starts_with($isbn, '979')) {
                return null;
            }

            return self::isValidIsbn13($isbn) ? $isbn : null;
        }

        if (preg_match('/^\d{9}[\dX]$/', $isbn) !== 1 || !self::isValidIsbn10($isbn)) {
            return null;
        }

        return self::isbn13FromIsbn10($isbn);
    }

    public static function isbn10FromIsbn13(string $isbn13): ?string
    {
        if (!str_starts_with($isbn13, '978') || !self::isValidIsbn13($isbn13)) {
            return null;
        }

        $firstNine = substr($isbn13, 3, 9);
        $sum = 0;
        for ($index = 0; $index < 9; ++$index) {
            $sum += (int) $firstNine[$index] * (10 - $index);
        }
        $check = (11 - ($sum % 11)) % 11;

        return $firstNine.($check === 10 ? 'X' : (string) $check);
    }

    private static function isValidIsbn10(string $isbn): bool
    {
        $sum = 0;
        for ($index = 0; $index < 10; ++$index) {
            $digit = $isbn[$index] === 'X' ? 10 : (int) $isbn[$index];
            $sum += $digit * (10 - $index);
        }

        return $sum % 11 === 0;
    }

    private static function isValidIsbn13(string $isbn): bool
    {
        $sum = 0;
        for ($index = 0; $index < 12; ++$index) {
            $sum += (int) $isbn[$index] * ($index % 2 === 0 ? 1 : 3);
        }

        return (10 - ($sum % 10)) % 10 === (int) $isbn[12];
    }

    private static function isbn13FromIsbn10(string $isbn10): string
    {
        $prefix = '978'.substr($isbn10, 0, 9);
        $sum = 0;
        for ($index = 0; $index < 12; ++$index) {
            $sum += (int) $prefix[$index] * ($index % 2 === 0 ? 1 : 3);
        }

        return $prefix.(string) ((10 - ($sum % 10)) % 10);
    }
}
