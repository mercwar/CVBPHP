<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — CTags & Header/DEF Extension Scraper
 * Location: programs\examples\symBrowser\AvisSymbolIndexer.php
 */
final class AvisSymbolIndexer
{
    public string $projectDir;
    public string $redistDir;
    public string $headerDir;
    public string $defDir;
    public string $dllDir;
    public string $libDir;
    public string $ctagsExe;
    public string $tagsFile;

    /**
     * @var array<string, array{
     *   module: string,
     *   dll: string,
     *   def: string,
     *   header: string,
     *   lib: string,
     *   symbols: array<string, array<string, mixed>>
     * }>
     */
    public array $catalog = [];

    /** @var string[] */
    public array $moduleNames = [];

    public bool $usedCtags = false;

    public function __construct(string $projectDir = '')
    {
        AvisDll::init();
        AvisRoot::init();
        AvisFio::init();

        if ($projectDir === '' || !AvisRoot::dirExists(AvisRoot::makePath($projectDir, 'ext\\redist'))) {
            $detected = AvisRoot::getRootDir();
            $projectDir = ($detected !== '' && AvisRoot::dirExists(AvisRoot::makePath($detected, 'ext\\redist')))
                ? $detected
                : 'C:\\Mercwar-AI\\CVBPHP\\v1.4';
        }

        $this->projectDir = rtrim($projectDir, "\\/");
        $this->redistDir  = AvisRoot::makePath($this->projectDir, 'ext\\redist');
        $this->headerDir  = AvisRoot::makePath($this->redistDir, 'header');
        $this->defDir     = AvisRoot::makePath($this->redistDir, 'def');
        $this->dllDir     = AvisRoot::makePath($this->redistDir, 'dll');
        $this->libDir     = AvisRoot::makePath($this->redistDir, 'lib');
        $this->ctagsExe   = AvisRoot::makePath($this->dllDir, 'ctags.exe');
        $this->tagsFile   = AvisRoot::makePath($this->redistDir, 'avis_ext.tags');
    }

    public function scan(): void
    {
        $this->catalog   = [];
        $this->usedCtags = false;

        $ctagsRecords = [];
        if (AvisFio::fileExists($this->ctagsExe) && AvisRoot::dirExists($this->headerDir)) {
            $cmd = sprintf(
                '"%s" --fields=+nKSt --c-kinds=+pxdstg -f "%s" "%s\\*.h" 2>nul',
                $this->ctagsExe,
                $this->tagsFile,
                $this->headerDir
            );
            @exec($cmd, $outLines, $exitCode);

            if ($exitCode === 0 && AvisFio::fileExists($this->tagsFile)) {
                $this->usedCtags = true;
                $ctagsRecords    = $this->parseCtagsFile($this->tagsFile);
            }
        }

        $headerSymbols = [];
        $headerFiles   = AvisRoot::listFolder($this->headerDir, '*.h');
        foreach ($headerFiles as $hFile) {
            if (str_ends_with(strtolower($hFile), '_internal.h')) {
                continue;
            }
            $fullHPath = AvisRoot::makePath($this->headerDir, $hFile);
            $modName   = strtolower(pathinfo($hFile, PATHINFO_FILENAME));
            foreach ($this->scrapeHeaderFile($fullHPath, $modName) as $symName => $entry) {
                $headerSymbols[$symName] = $entry;
            }
        }

        foreach ($ctagsRecords as $symName => $tagInfo) {
            if (str_ends_with(strtolower($tagInfo['header']), '_internal.h')) {
                continue;
            }
            if (isset($headerSymbols[$symName])) {
                if ($headerSymbols[$symName]['line'] === 0 && $tagInfo['line'] > 0) {
                    $headerSymbols[$symName]['line'] = $tagInfo['line'];
                }
                if ($tagInfo['signature'] !== '' && strlen($tagInfo['signature']) > strlen($headerSymbols[$symName]['signature'])) {
                    $headerSymbols[$symName]['signature'] = $tagInfo['signature'];
                }
            } else {
                $headerSymbols[$symName] = $tagInfo;
            }
        }

        $defFiles = AvisRoot::listFolder($this->defDir, '*.def');
        foreach ($defFiles as $defFile) {
            $this->scrapeDefFile(AvisRoot::makePath($this->defDir, $defFile), $headerSymbols);
        }

        foreach ($headerSymbols as $symName => $entry) {
            $mod = $entry['module'];
            if (!isset($this->catalog[$mod])) {
                $this->catalog[$mod] = [
                    'module'  => $mod,
                    'dll'     => AvisFio::fileExists(AvisRoot::makePath($this->dllDir, $mod . '.dll')) ? ($mod . '.dll') : '',
                    'def'     => '',
                    'header'  => $entry['header'],
                    'lib'     => AvisFio::fileExists(AvisRoot::makePath($this->libDir, $mod . '.lib')) ? ($mod . '.lib') : '',
                    'symbols' => [],
                ];
            }
            if (!isset($this->catalog[$mod]['symbols'][$symName])) {
                $this->catalog[$mod]['symbols'][$symName] = $entry;
            }
        }

        ksort($this->catalog, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($this->catalog as &$modData) {
            ksort($modData['symbols'], SORT_NATURAL | SORT_FLAG_CASE);
        }
        unset($modData);

        $this->moduleNames = array_keys($this->catalog);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function parseCtagsFile(string $tagsPath): array
    {
        $raw = AvisFio::readAllUtf8($tagsPath);
        if ($raw === '') {
            return [];
        }

        $records = [];
        $lines   = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        foreach ($lines as $line) {
            if ($line === '' || str_starts_with($line, '!_TAG_')) {
                continue;
            }

            $parts = explode("\t", $line);
            if (count($parts) < 4) {
                continue;
            }

            $symName  = trim($parts[0]);
            $filePath = trim($parts[1]);
            $exCmd    = trim($parts[2], "/^$;\" \t");
            $kind     = trim($parts[3]);
            $modName  = strtolower(pathinfo($filePath, PATHINFO_FILENAME));
            $lineNum  = 0;
            $sig      = $exCmd;

            for ($i = 4; $i < count($parts); $i++) {
                if (str_starts_with($parts[$i], 'line:')) {
                    $lineNum = (int) substr($parts[$i], 5);
                } elseif (str_starts_with($parts[$i], 'signature:')) {
                    $sig = $exCmd . ' ' . substr($parts[$i], 10);
                }
            }

            $records[$symName] = [
                'name'      => $symName,
                'module'    => $modName,
                'dll'       => $modName . '.dll',
                'kind'      => $kind !== '' ? $kind : 'symbol',
                'signature' => preg_replace('/\s+/', ' ', trim($sig)) ?? $symName,
                'header'    => basename($filePath),
                'line'      => $lineNum,
            ];
        }

        return $records;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function scrapeHeaderFile(string $headerPath, string $moduleName): array
    {
        $content = AvisFio::readAllUtf8($headerPath);
        if ($content === '') {
            return [];
        }

        $headerBase = basename($headerPath);
        $found      = [];
        $rawLines   = preg_split('/\r\n|\r|\n/', $content) ?: [];

        foreach ($rawLines as $idx => $lineText) {
            $trimmed = trim($lineText);
            if (preg_match('/^#\s*define\s+([A-Za-z_][A-Za-z0-9_]*)\s+(.+)$/', $trimmed, $m)) {
                $defName = $m[1];
                if (str_ends_with($defName, '_H') || str_ends_with($defName, '_API') || str_ends_with($defName, '_CALL')) {
                    continue;
                }
                $found[$defName] = [
                    'name'      => $defName,
                    'module'    => $moduleName,
                    'dll'       => $moduleName . '.dll',
                    'kind'      => 'define',
                    'signature' => $trimmed,
                    'header'    => $headerBase,
                    'line'      => $idx + 1,
                ];
            }
        }

        $clean = preg_replace('/\/\*.*?\*\//s', '', $content) ?? $content;

        if (preg_match_all('/^[ \t]*([A-Za-z_][\w\s\*()]*?\b([A-Za-z_][A-Za-z0-9_]*)\s*\([^;\{]*?\))\s*;/m', $clean, $fnMatches, PREG_SET_ORDER)) {
            foreach ($fnMatches as $match) {
                $fullProto = preg_replace('/\s+/', ' ', trim($match[1])) ?? trim($match[1]);
                $fnName    = $match[2];
                if (in_array($fnName, ['if', 'while', 'for', 'switch', 'sizeof', 'defined'], true)) {
                    continue;
                }
                $found[$fnName] = [
                    'name'      => $fnName,
                    'module'    => $moduleName,
                    'dll'       => $moduleName . '.dll',
                    'kind'      => 'prototype',
                    'signature' => $fullProto . ';',
                    'header'    => $headerBase,
                    'line'      => $this->findLineNumber($rawLines, $fnName),
                ];
            }
        }

        if (preg_match_all('/typedef\s+struct\s+[A-Za-z0-9_]*\s*\{[^}]*\}\s*([A-Za-z_][A-Za-z0-9_]*)\s*;/s', $clean, $stMatches, PREG_SET_ORDER)) {
            foreach ($stMatches as $match) {
                $structBlock = preg_replace('/\s+/', ' ', trim($match[0])) ?? trim($match[0]);
                $structName  = $match[1];
                $found[$structName] = [
                    'name'      => $structName,
                    'module'    => $moduleName,
                    'dll'       => $moduleName . '.dll',
                    'kind'      => 'struct',
                    'signature' => $structBlock,
                    'header'    => $headerBase,
                    'line'      => $this->findLineNumber($rawLines, $structName),
                ];
}
}
return $found;
}
/**
* @param array<string, array<string, mixed>> $headerSymbols
*/
private function scrapeDefFile(string $defPath, array $headerSymbols): void
{
$content = AvisFio::readAllUtf8($defPath);
if ($content === '') {
return;
}
$defBase    = basename($defPath);
$moduleName = strtolower(pathinfo($defBase, PATHINFO_FILENAME));
$dllName    = $moduleName . '.dll';
$lines      = preg_split('/\r\n|\r|\n/', $content) ?: [];
$inExports  = false;
$headerCandidate = AvisRoot::makePath($this->headerDir, $moduleName . '.h');
$libCandidate    = AvisRoot::makePath($this->libDir, $moduleName . '.lib');
$this->catalog[$moduleName] = [
'module'  => $moduleName,
'dll'     => $dllName,
'def'     => $defBase,
'header'  => AvisFio::fileExists($headerCandidate) ? ($moduleName . '.h') : '',
'lib'     => AvisFio::fileExists($libCandidate) ? ($moduleName . '.lib') : '',
'symbols' => [],
];
foreach ($lines as $idx => $rawLine) {
$line = trim(preg_replace('/;.*$/', '', $rawLine) ?? '');
if ($line === '') {
continue;
}
if (preg_match('/^LIBRARY\s+([A-Za-z0-9_.]+)/i', $line, $libMatch)) {
$libBase = pathinfo($libMatch[1], PATHINFO_FILENAME);
$dllName = $libBase . '.dll';
$this->catalog[$moduleName]['dll'] = $dllName;
continue;
}
if (strcasecmp($line, 'EXPORTS') === 0) {
$inExports = true;
continue;
}
if (!$inExports) {
continue;
}
$tokens  = preg_split('/\s+/', $line) ?: [];
$symName = $tokens[0] ?? '';
if ($symName === '') {
continue;
}
$isData = in_array('DATA', $tokens, true);
$hdr    = $headerSymbols[$symName] ?? null;
$this->catalog[$moduleName]['symbols'][$symName] = [
'name'      => $symName,
'module'    => $moduleName,
'dll'       => $dllName,
'kind'      => $isData ? 'export_data' : 'export_func',
'signature' => $hdr !== null ? $hdr['signature'] : ($symName . ($isData ? ' [DATA]' : '()')),
'header'    => $hdr !== null ? $hdr['header'] : ($this->catalog[$moduleName]['header'] ?: $defBase),
'line'      => $hdr !== null && $hdr['line'] > 0 ? $hdr['line'] : ($idx + 1),
];
}
}
/**
* @param string[] $lines
*/
private function findLineNumber(array $lines, string $needle): int
{
foreach ($lines as $idx => $line) {
if (str_contains($line, $needle)) {
return $idx + 1;
}
}
return 0;
}
}