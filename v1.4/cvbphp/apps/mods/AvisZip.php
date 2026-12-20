<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';

/**
 * CVBPHP v1.4 — Everyday ZIP Archive & WebView2 Browser Class Mods
 * Wraps: avis_zip.dll & avis_wv2.dll (+ WebView2Loader.dll)
 */
final class AvisZip
{
    private const DLL = 'avis_zip.dll';

    public static function packFolder(string $sourceDir, string $zipFilePath): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisZip_PackFolderA', $sourceDir, $zipFilePath) !== 0;
    }

    public static function extractTo(string $zipFilePath, string $destDir): bool
    {
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisZip_ExtractToA', $zipFilePath, $destDir) !== 0;
    }
}

final class AvisWv2
{
    private const DLL = 'avis_wv2.dll';

    public static function init(): bool
    {
        AvisCore::load('WebView2Loader.dll');
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisWv2_Init') !== 0;
    }

    public static function attach(int $parentHwnd, string $initialUrl = 'about:blank'): int
    {
        self::init();
        return (int) AvisCore::call(self::DLL, 'AvisWv2_AttachA', $parentHwnd, $initialUrl);
    }

    public static function navigate(int $wvHandle, string $url): bool
    {
        if ($wvHandle === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisWv2_NavigateA', $wvHandle, $url) !== 0;
    }

    public static function setHtml(int $wvHandle, string $html): bool
    {
        if ($wvHandle === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisWv2_SetHtmlA', $wvHandle, $html) !== 0;
    }

    public static function evalJs(int $wvHandle, string $jsCode): bool
    {
        if ($wvHandle === 0) {
            return false;
        }
        return (int) AvisCore::call(self::DLL, 'AvisWv2_EvalJsA', $wvHandle, $jsCode) !== 0;
    }
}
