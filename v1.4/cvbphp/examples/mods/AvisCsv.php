<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Standalone CSV Table Parser & Serializer Class Mod
 * Wraps: avis_csv.dll
 */
final class AvisCsv
{
    private const DLL = 'avis_csv.dll';

    /**
     * @return array<int, string[]>
     */
    public static function parse(string $csvText, string $delimiter = ','): array
    {
        AvisCore::load(self::DLL);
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
        AvisCore::load(self::DLL);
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
