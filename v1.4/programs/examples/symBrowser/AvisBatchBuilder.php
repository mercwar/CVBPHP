<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — Reference JSON Exporter, AI Prompt Packet Builder & PHP Wrapper Generator
 * Location: programs\examples\symBrowser\AvisBatchBuilder.php
 */
final class AvisBatchBuilder
{
    private AvisSymbolIndexer $indexer;
    public string $registryJsonFile;

    public function __construct(AvisSymbolIndexer $indexer)
    {
        $this->indexer          = $indexer;
        $this->registryJsonFile = rtrim($indexer->redistDir, '\\/') . DIRECTORY_SEPARATOR . 'avis_symbol_table.json';
    }

    public function saveReferenceTableJson(): string
    {
        $payload = [
            'generated_at' => date('c'),
            'redist_dir'   => $this->indexer->redistDir,
            'ctags_exe'    => $this->indexer->ctagsExe,
            'used_ctags'   => $this->indexer->usedCtags,
            'module_count' => count($this->indexer->catalog),
            'modules'      => $this->indexer->catalog,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($this->registryJsonFile, $json);
        }

        return $this->registryJsonFile;
    }

    /**
     * @param array<string, array<string, mixed>> $selectedBatch
     */
    public function buildPromptPacket(array $selectedBatch): string
    {
        if (empty($selectedBatch)) {
            return "Select symbols from the left list (double-click or click 'Add Symbol ->' / 'Add Whole Module ->') to build a custom header & export batch to send to AI.";
        }

        $grouped = [];
        foreach ($selectedBatch as $sym) {
            $grouped[$sym['module']][] = $sym;
        }

        $out   = [];
        $out[] = "### AVIS / CVBPHP v1.4 — Custom Extension Symbol & Header Batch";
        $out[] = "Redist Root : " . $this->indexer->redistDir;
        $out[] = "Runtime     : Windows 11 x64 | MSVC | PHP 8.5 NTS x64 (Zero FFI via avis_php.dll)";
        $out[] = "";
        $out[] = "#### Selected Modules, Headers & Exported Signatures:";

        foreach ($grouped as $modName => $syms) {
            $meta  = $this->indexer->catalog[$modName] ?? ['dll' => $modName . '.dll', 'header' => '', 'def' => '', 'lib' => ''];
            $out[] = sprintf(
                "- **%s** (`dll\\%s` | `header\\%s` | `def\\%s` | `lib\\%s`)",
                strtoupper($modName),
                $meta['dll'],
                $meta['header'] !== '' ? $meta['header'] : 'none',
                $meta['def'] !== '' ? $meta['def'] : 'none',
                $meta['lib'] !== '' ? $meta['lib'] : 'none'
            );

            foreach ($syms as $s) {
                $out[] = sprintf(
                    "  - `[%s]` `%s` -> `%s` (%s:%d)",
                    $s['kind'],
                    $s['name'],
                    $s['signature'],
                    $s['header'],
                    $s['line']
                );
            }
            $out[] = "";
        }

        $out[] = "#### Request:";
        $out[] = "Write complete, copy-pasteable AVIS / CVBPHP v1.4 `.php` code using these exact exported symbols and header signatures (Zero FFI, using `AvisRuntime::callDll()`, clear variable names like `\$DLL` and `\$app`, and zero placeholders).";

        return implode("\r\n", $out);
    }

    public function generatePhpWrapper(string $modName): string
    {
        if (!isset($this->indexer->catalog[$modName])) {
            return '';
        }

        $modMeta   = $this->indexer->catalog[$modName];
        $dllName   = $modMeta['dll'];
        $className = 'Avis' . str_replace(' ', '', ucwords(str_replace(['avis_', '_'], ['', ' '], $modName)));
        $fileName  = (str_starts_with($modName, 'avis_') ? $modName : ('avis_' . $modName)) . '.php';
        $outPath   = rtrim($this->indexer->projectDir, '\\/') . DIRECTORY_SEPARATOR . $fileName;

        $methods = [];
        foreach ($modMeta['symbols'] as $sym) {
            if ($sym['kind'] !== 'export_func') {
                continue;
            }
            $exportName = $sym['name'];
            $shortName  = preg_replace('/^[A-Za-z0-9]+_/', '', $exportName) ?? $exportName;
            $phpMethod  = lcfirst($shortName);
            if ($phpMethod === '' || is_numeric($phpMethod[0])) {
                $phpMethod = 'call' . $exportName;
            }

            $methods[] = <<<PHP
    /**
     * {$sym['signature']}
     */
    public static function {$phpMethod}(mixed ...\$args): mixed
    {
        return AvisRuntime::callDll(self::DLL_NAME, '{$exportName}', ...\$args);
    }
PHP;
        }

        $methodsBlock = implode("\n\n", $methods);
        $code = <<<PHP
<?php
declare(strict_types=1);

require_once __DIR__ . '/avis_runtime.php';

/**
 * AVIS / CVBPHP v1.4 — Auto-Generated Wrapper for {$dllName}
 * Source Header: {$modMeta['header']} | DEF: {$modMeta['def']}
 */
final class {$className}
{
    private const DLL_NAME = '{$dllName}';

    public static function init(): int
    {
        return AvisRuntime::loadDll(self::DLL_NAME);
    }

{$methodsBlock}
}
PHP;

        file_put_contents($outPath, $code . "\r\n");
        return $outPath;
    }

    public function copyToClipboard(int $hwndOwner, string $text): bool
    {
        $bytes = strlen($text) + 1;
        $hMem  = (int) AvisWin32::GlobalAlloc(0x0042, $bytes);
        if ($hMem === 0) {
            return false;
        }

        $pMem = (int) AvisWin32::GlobalLock($hMem);
        if ($pMem === 0) {
            AvisWin32::GlobalFree($hMem);
            return false;
        }

        for ($i = 0; $i < strlen($text); $i++) {
            AvisDll::writeI32($pMem, $i, ord($text[$i]));
        }
        AvisWin32::GlobalUnlock($hMem);

        if ((int) AvisWin32::OpenClipboard($hwndOwner) !== 0) {
            AvisWin32::EmptyClipboard();
            AvisWin32::SetClipboardData(1, $hMem);
            AvisWin32::CloseClipboard();
            return true;
        }

        AvisWin32::GlobalFree($hMem);
        return false;
    }
}
