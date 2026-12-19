<?php
defined('ABSPATH') || exit;

/**
 * The text of an uploaded CSV file, as UTF-8: every CSV import reads its
 * file through here. Known: UTF-8 (with or without a byte order mark),
 * UTF-16 (Excel's "Unicode Text"; with or without the mark) and
 * Windows-1253 (the plain "CSV" of a Greek Excel). Anything else is
 * refused as a whole, so no import writes names with wrong letters.
 */
class Supportivo_CSV_Text
{
    /** @return string|WP_Error */
    public static function to_utf8(string $text)
    {
        $utf8 = self::convert($text);
        if ($utf8 === null) {
            return new WP_Error('encoding', self::message());
        }
        // Lines that end only with a carriage return ("CSV (Macintosh)").
        return strpos($utf8, "\n") === false ? str_replace("\r", "\n", $utf8) : $utf8;
    }

    public static function message(): string
    {
        return __('Nothing was imported: the letters of this file could not be read (unknown text encoding). In Excel choose Save As, then "CSV UTF-8 (Comma delimited)", and upload the new file.', 'supportivo-ticketing-helpdesk');
    }

    /** What separates the columns: tab (Excel's Unicode Text), semicolon (Excel in many European languages) or comma. */
    public static function separator(string $text): string
    {
        $first = (string) strtok($text, "\n");
        $best  = ',';
        foreach ([';', "\t"] as $sep) {
            if (substr_count($first, $sep) > substr_count($first, $best)) {
                $best = $sep;
            }
        }
        return $best;
    }

    protected static function convert(string $text): ?string
    {
        if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
            $text = substr($text, 3);
            return self::is_utf8($text) ? $text : null;
        }
        if (strncmp($text, "\xFF\xFE", 2) === 0) {
            return self::from_utf16(substr($text, 2), 'UTF-16LE');
        }
        if (strncmp($text, "\xFE\xFF", 2) === 0) {
            return self::from_utf16(substr($text, 2), 'UTF-16BE');
        }
        if (strpos($text, "\0") !== false) {
            // No mark: the zero bytes of its commas and line ends show the order.
            $odd = $even = 0;
            for ($i = strpos($text, "\0"); $i !== false; $i = strpos($text, "\0", $i + 1)) {
                $i % 2 ? $odd++ : $even++;
            }
            return $odd && $even ? null : self::from_utf16($text, $odd ? 'UTF-16LE' : 'UTF-16BE');
        }
        if (self::is_utf8($text)) {
            return $text;
        }
        // ISO-8859-7 (LibreOffice) is the same but for the "Ά", a paragraph sign here.
        $text = (string) preg_replace('/\xB6(?=[\xC1-\xFE])/', "\xA2", $text);
        return self::is_greek($text) ? self::from_greek($text) : null;
    }

    /** PCRE checks it with the u flag, on every WordPress version. */
    protected static function is_utf8(string $text): bool
    {
        return strpos($text, "\0") === false && preg_match('//u', $text) === 1;
    }

    protected static function from_utf16(string $text, string $from): ?string
    {
        if (strlen($text) % 2) {
            return null; // cut in the middle of a letter
        }
        if (function_exists('mb_convert_encoding') && function_exists('mb_check_encoding')) {
            $utf8 = mb_check_encoding($text, $from) ? mb_convert_encoding($text, 'UTF-8', $from) : null;
        } else {
            $utf8 = function_exists('iconv') ? @iconv($from, 'UTF-8', $text) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- false for a broken file, answered below
        }
        return is_string($utf8) && self::is_utf8($utf8) ? $utf8 : null;
    }

    /**
     * Whether the bytes are Windows-1253 text. Greek letters come in whole
     * words, so a file of another one-byte encoding is told apart: Western
     * languages have single accented letters among Latin ones, and in the
     * Cyrillic, Hebrew or DOS Greek ones the same bytes give what Greek
     * never or hardly ever has (a final sigma inside a word, a capital after
     * a small letter, the letter of "Μαΰστρος", two accents in a
     * word, a sign inside a word, most words ending in a consonant that ends
     * no Greek word, or bytes that are no letter).
     * When in doubt it is refused: the message says how to save the file.
     */
    protected static function is_greek(string $text): bool
    {
        if (preg_match('/[\x81\x88\x8A\x8C-\x90\x98\x9A\x9C-\x9F\xAA\xD2\xFF]/', $text)) {
            return false; // not used in Windows-1253
        }
        $high = preg_match_all('/[\x80-\xFF]/', $text);
        if (4 * preg_match_all('/[\xCE\xCF][\x80-\xBF]/', $text) > $high) {
            return false; // UTF-8 with a broken letter somewhere
        }
        $letter = '\xA2\xB8-\xBA\xBC\xBE-\xFE';
        $words  = (int) preg_match_all('/[A-Za-z' . $letter . ']*[' . $letter . '][A-Za-z' . $letter . ']*/', $text, $found);
        if (!$words) {
            // Only signs, such as the euro or a dash: never next to a letter,
            // where other encodings (DOS, Macintosh) have accented letters.
            return !preg_match('/[A-Za-z][\x80-\x9F\xA1-\xFF]|[\x80-\x9F\xA1-\xFF][A-Za-z]/', $text);
        }
        if (!preg_match('/[\xA2\xB8-\xBA\xBC\xBE\xBF\xC1-\xDF\xFC-\xFE]/', $text)) {
            return false; // no capital and no accent at all: Hebrew
        }
        if (preg_match('/[' . $letter . '][\x80-\x87\x89\xA3-\xAC\xAE-\xB3\xB5][' . $letter . ']/', $text)) {
            return false; // a sign inside a word
        }
        $greek = $other = $ends = 0;
        foreach ($found[0] as $word) {
            if (preg_match('/^[\xC1-\xD9ABEHIKMNOPTXYZ]+$|^[\xC1-\xD9][\xDC-\xDF\xE1-\xFE]{3,}[\xC1-\xD9][\xDC-\xDF\xE1-\xFE]{3,}$/', $word) && !preg_match('/^[\xC1-\xD9]+$/', $word)) {
                continue; // a Latin capital that looks the same ("EΠΕ"), or a name of two words ("ΤεχνοΔομή"): says nothing
            }
            $count = preg_match_all('/[' . $letter . ']/', $word);
            $wrong = preg_match('/\xF2[' . $letter . ']|[\xDC-\xFE][\xA2\xB8-\xBA\xBC\xBE\xBF\xC1-\xDB]|\xE0/', $word)
                || preg_match_all('/[\xA2\xB8-\xBA\xBC\xBE\xBF\xDC-\xDF\xFC-\xFE]/', $word) > 1
                || strpos($word, "\xC0") !== false && !preg_match('/[\xC1-\xDF\xE1-\xFE]\xC0/', $word);
            if ($wrong || ($count < 3 && $count < strlen($word))) {
                $other++;
            } elseif (strlen($word) > 1) {
                $greek++;
                // Greek words end in a vowel, ς, ν or ρ; a few names and short forms do not ("Μιχαήλ").
                $ends += preg_match('/[\xE2-\xE4\xE6\xE8\xEA-\xEC\xEE\xF0\xF3\xF4\xF6-\xF8]$/', $word);
            }
        }
        return $greek > 0 && $other * 10 <= $greek && ($ends < 2 || $ends * 2 <= $greek);
    }

    protected static function from_greek(string $text): string
    {
        static $map = null;
        if ($map === null) {
            $codes = [
                0x80 => 0x20AC, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021,
                0x89 => 0x2030, 0x8B => 0x2039, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022,
                0x96 => 0x2013, 0x97 => 0x2014, 0x99 => 0x2122, 0x9B => 0x203A, 0xA1 => 0x0385, 0xA2 => 0x0386, 0xAF => 0x2015,
            ];
            foreach ([0xA0, 0xA3, 0xA4, 0xA5, 0xA6, 0xA7, 0xA8, 0xA9, 0xAB, 0xAC, 0xAD, 0xAE, 0xB0, 0xB1, 0xB2, 0xB3, 0xB5, 0xB6, 0xB7, 0xBB, 0xBD] as $same) {
                $codes[$same] = $same;
            }
            foreach (array_merge([0xB4, 0xB8, 0xB9, 0xBA, 0xBC], range(0xBE, 0xFE)) as $greek) {
                $codes[$greek] = $greek + 0x2D0;
            }
            $map = [];
            foreach ($codes as $byte => $code) {
                $map[chr($byte)] = $code < 0x800
                    ? chr(0xC0 | $code >> 6) . chr(0x80 | $code & 0x3F)
                    : chr(0xE0 | $code >> 12) . chr(0x80 | $code >> 6 & 0x3F) . chr(0x80 | $code & 0x3F);
            }
        }
        return strtr($text, $map);
    }
}
