<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday XML & CSV Class Mods
 * Wraps: avis_xml.dll & avis_csv.dll
 */
final class AvisXml
{
    private const DLL = 'avis_xml.dll';

    public static function validate(string $xml): bool
    {
        if (AvisCore::load(self::DLL) !== 0) {
            $rc = AvisCore::call(self::DLL, 'AvisXml_Validate', $xml);
            if ($rc !== false) {
                return (int) $rc !== 0;
            }
        }
        return @simplexml_load_string($xml) !== false;
    }

    public static function getTagText(string $xml, string $tagName, string $default = ''): string
    {
        if (AvisCore::load(self::DLL) !== 0) {
            $buf = AvisCore::alloc(8192);
            if ($buf !== 0) {
                try {
                    $rc = AvisCore::call(self::DLL, 'AvisXml_GetTagTextA', $xml, $tagName, $buf, 8192);
                    if ($rc !== false && (int) $rc !== 0) {
                        return AvisCore::readUtf8($buf, 8192);
                    }
                } finally {
                    AvisCore::free($buf);
                }
            }
        }
        if (preg_match('/<' . preg_quote($tagName, '/') . '\b[^>]*>(.*?)<\/' . preg_quote($tagName, '/') . '>/s', $xml, $m)) {
            return trim($m[1]);
        }
        return $default;
    }
}

final class AvisCsv
{
    private const DLL = 'avis_csv.dll';

    /**
     * @return array<int, string[]>
     */
    public static function parse(string $csvText, string $delimiter = ','): array
    {
        $rows  = [];
        $lines = preg_split('/\r\n|\r|\n/', trim($csvText)) ?: [];
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $rows[] = str_getcsv($line, $delimiter);
        }
        return $rows;
    }

    /**
     * @param array<int, string[]> $rows
     */
    public static function stringify(array $rows, string $delimiter = ','): string
    {
        $out = [];
        foreach ($rows as $row) {
            $escaped = array_map(static function (string $cell) use ($delimiter): string {
                if (str_contains($cell, $delimiter) || str_contains($cell, '"') || str_contains($cell, "\n")) {
                    return '"' . str_replace('"', '""', $cell) . '"';
                }
                return $cell;
            }, $row);
            $out[] = implode($delimiter, $escaped);
        }
        return implode("\r\n", $out);
    }
}
