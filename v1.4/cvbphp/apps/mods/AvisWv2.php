<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisRoot.php';

/**
 * CVBPHP v1.4 — WebView2 Headless & GUI Head Class Mod
 * Maps 100% to all 27 exports in AVIS_WV2.H (avis_wv2.dll).
 */
final class AvisWv2
{
    private const DLL_MASTER   = 'avis_wv2.dll';
    private const DLL_HEAD     = 'avis_wv2_head.dll';
    private const DLL_HEADLESS = 'avis_wv2_headless.dll';
    private const BUF_CAP      = 16384;

    public static function bootSuite(): bool
    {
        AvisCore::load('WebView2Loader.dll');
        AvisCore::load(self::DLL_HEADLESS);
        AvisCore::load(self::DLL_HEAD);
        return AvisCore::load(self::DLL_MASTER) !== 0;
    }

    public static function initHeadless(string $userDataDir = '', string $extraArgs = '', bool $wide = true): bool
    {
        self::bootSuite();
        if (!$wide) {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_InitHeadlessA', $userDataDir, $extraArgs) !== 0;
        }
        $wDir  = $userDataDir !== '' ? AvisRoot::utf8ToWide($userDataDir) : 0;
        $wArgs = $extraArgs !== '' ? AvisRoot::utf8ToWide($extraArgs) : 0;
        try {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_InitHeadlessW', $wDir, $wArgs) !== 0;
        } finally {
            AvisCore::free($wDir);
            AvisCore::free($wArgs);
        }
    }

    public static function isReady(): bool
    {
        return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_IsReady') !== 0;
    }

    public static function pumpEvents(int $maxIterations = 32): void
    {
        AvisCore::call(self::DLL_MASTER, 'AvisWv2_PumpEvents', $maxIterations);
    }

    public static function shutdown(): void
    {
        AvisCore::call(self::DLL_MASTER, 'AvisWv2_Shutdown');
    }

    public static function createHeadless(): int
    {
        self::bootSuite();
        return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_CreateHeadless');
    }

    public static function attachHead(int $parentHwnd, int $x, int $y, int $width, int $height): int
    {
        self::bootSuite();
        return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_AttachHead', $parentHwnd, $x, $y, $width, $height);
    }

    public static function resizeHead(int $hView, int $x, int $y, int $width, int $height): bool
    {
        return $hView !== 0 && (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_ResizeHead', $hView, $x, $y, $width, $height) !== 0;
    }

    public static function showHead(int $hView, bool $visible = true): bool
    {
        return $hView !== 0 && (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_ShowHead', $hView, $visible ? 1 : 0) !== 0;
    }

    public static function openDevTools(int $hView): bool
    {
        return $hView !== 0 && (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_OpenDevTools', $hView) !== 0;
    }

    public static function close(int $hView): bool
    {
        return $hView !== 0 && (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_Close', $hView) !== 0;
    }

    public static function navigate(int $hView, string $url, bool $wide = true): bool
    {
        if ($hView === 0) {
            return false;
        }
        if (!$wide) {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_NavigateA', $hView, $url) !== 0;
        }
        $wUrl = AvisRoot::utf8ToWide($url);
        if ($wUrl === 0) {
            return false;
        }
        try {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_NavigateW', $hView, $wUrl) !== 0;
        } finally {
            AvisCore::free($wUrl);
        }
    }

    public static function setHtml(int $hView, string $html, bool $wide = true): bool
    {
        if ($hView === 0) {
            return false;
        }
        if (!$wide) {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_SetHtmlA', $hView, $html) !== 0;
        }
        $wHtml = AvisRoot::utf8ToWide($html);
        if ($wHtml === 0) {
            return false;
        }
        try {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_SetHtmlW', $hView, $wHtml) !== 0;
        } finally {
            AvisCore::free($wHtml);
        }
    }

    public static function reload(int $hView): bool
    {
        return $hView !== 0 && (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_Reload', $hView) !== 0;
    }

    public static function stop(int $hView): bool
    {
        return $hView !== 0 && (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_Stop', $hView) !== 0;
    }

    public static function getUrl(int $hView, bool $wide = true): string
    {
        return self::queryViewString($hView, 'AvisWv2_GetUrlW', 'AvisWv2_GetUrlA', $wide);
    }

    public static function getTitle(int $hView, bool $wide = true): string
    {
        return self::queryViewString($hView, 'AvisWv2_GetTitleW', 'AvisWv2_GetTitleA', $wide);
    }

    public static function execScript(int $hView, string $jsCode, int $timeoutMs = 5000, bool $wide = true): string
    {
        if ($hView === 0) {
            return '';
        }
        if (!$wide) {
            $buf = AvisCore::alloc(self::BUF_CAP);
            if ($buf === 0) {
                return '';
            }
            try {
                $rc = (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_ExecScriptA', $hView, $jsCode, $buf, self::BUF_CAP, $timeoutMs);
                return $rc !== 0 ? AvisCore::readUtf8($buf, self::BUF_CAP) : '';
            } finally {
                AvisCore::free($buf);
            }
        }

        $wJs  = AvisRoot::utf8ToWide($jsCode);
        $wOut = AvisCore::alloc(self::BUF_CAP * 2);
        if ($wJs === 0 || $wOut === 0) {
            AvisCore::free($wJs);
            AvisCore::free($wOut);
            return '';
        }
        try {
            $rc = (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_ExecScriptW', $hView, $wJs, $wOut, self::BUF_CAP, $timeoutMs);
            return $rc !== 0 ? AvisRoot::wideToUtf8($wOut, self::BUF_CAP) : '';
        } finally {
            AvisCore::free($wJs);
            AvisCore::free($wOut);
        }
    }

    public static function postMessage(int $hView, string $jsonOrText, bool $wide = true): bool
    {
        if ($hView === 0) {
            return false;
        }
        if (!$wide) {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_PostMessageA', $hView, $jsonOrText) !== 0;
        }
        $wMsg = AvisRoot::utf8ToWide($jsonOrText);
        if ($wMsg === 0) {
            return false;
        }
        try {
            return (int) AvisCore::call(self::DLL_MASTER, 'AvisWv2_PostMessageW', $hView, $wMsg) !== 0;
        } finally {
            AvisCore::free($wMsg);
        }
    }

    public static function popMessage(int $hView, bool $wide = true): string
    {
        return self::queryViewString($hView, 'AvisWv2_PopMessageW', 'AvisWv2_PopMessageA', $wide);
    }

    private static function queryViewString(int $hView, string $fnW, string $fnA, bool $wide): string
    {
        if ($hView === 0) {
            return '';
        }
        if (!$wide) {
            $buf = AvisCore::alloc(self::BUF_CAP);
            if ($buf === 0) {
                return '';
            }
            try {
                $rc = (int) AvisCore::call(self::DLL_MASTER, $fnA, $hView, $buf, self::BUF_CAP);
                return $rc !== 0 ? AvisCore::readUtf8($buf, self::BUF_CAP) : '';
            } finally {
                AvisCore::free($buf);
            }
        }

        $wBuf = AvisCore::alloc(self::BUF_CAP * 2);
        if ($wBuf === 0) {
            return '';
        }
        try {
            $rc = (int) AvisCore::call(self::DLL_MASTER, $fnW, $hView, $wBuf, self::BUF_CAP);
            return $rc !== 0 ? AvisRoot::wideToUtf8($wBuf, self::BUF_CAP) : '';
        } finally {
            AvisCore::free($wBuf);
        }
    }
}
