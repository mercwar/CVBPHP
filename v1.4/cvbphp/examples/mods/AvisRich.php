<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisWinCtrl.php';

/**
 * CVBPHP v1.4 — Everyday Scintilla / RichEdit Code Editor Class Mod
 * Wraps: avis_rich.dll (+ Scintilla.dll / Lexilla.dll)
 */
final class AvisRich
{
    private const DLL = 'avis_rich.dll';

    public static function init(): bool
    {
        AvisCore::load('Lexilla.dll');
        AvisCore::load('Scintilla.dll');
        if (AvisCore::load(self::DLL) === 0) {
            return false;
        }
        $rc = AvisCore::call(self::DLL, 'AvisRich_Init');
        return $rc !== false;
    }

    public static function create(int $parent, int $id, int $x, int $y, int $w, int $h, bool $readOnly = false, string $lexer = 'php'): int
    {
        self::init();
        $hRich = AvisCore::invoke(self::DLL, 'AvisRich_CreateA', $parent, $id, $x, $y, $w, $h, $readOnly ? 1 : 0);
        if ($hRich !== 0) {
            self::setLexer($hRich, $lexer);
            return $hRich;
        }
        $style = 0x002000C4 | 0x00100000 | ($readOnly ? 0x0800 : 0);
        return AvisWinCtrl::createControl($parent, 'EDIT', $id, '', $x, $y, $w, $h, $style);
    }

    public static function setLexer(int $hRich, string $language = 'php'): void
    {
        if ($hRich !== 0) {
            AvisCore::call(self::DLL, 'AvisRich_SetLexerA', $hRich, $language);
        }
    }

    public static function setText(int $hRich, string $text): void
    {
        if ($hRich === 0) {
            return;
        }
        $rc = AvisCore::call(self::DLL, 'AvisRich_SetTextA', $hRich, $text);
        if ($rc === false) {
            AvisWinCtrl::setText($hRich, $text);
        }
    }

    public static function getText(int $hRich, int $maxBytes = 65536): string
    {
        if ($hRich === 0) {
            return '';
        }
        $buf = AvisCore::alloc($maxBytes);
        if ($buf !== 0) {
            try {
                $rc = AvisCore::call(self::DLL, 'AvisRich_GetTextA', $hRich, $buf, $maxBytes);
                if ($rc !== false && (int) $rc > 0) {
                    return AvisCore::readUtf8($buf, $maxBytes);
                }
            } finally {
                AvisCore::free($buf);
            }
        }
        return AvisWinCtrl::getText($hRich, $maxBytes);
    }

    public static function appendText(int $hRich, string $text): void
    {
        if ($hRich === 0 || $text === '') {
            return;
        }
        $rc = AvisCore::call(self::DLL, 'AvisRich_AppendTextA', $hRich, $text);
        if ($rc === false) {
            $cur = self::getText($hRich, 65536) . $text;
            if (strlen($cur) > 32000) {
                $cur = substr($cur, -24000);
            }
            self::setText($hRich, $cur);
        }
    }
}
