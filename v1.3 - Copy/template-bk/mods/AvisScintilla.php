<?php
class AvisScintilla {
    // Core Scintilla Messages
    public const SCI_GETLENGTH = 2006;
    public const SCI_GETCURRENTPOS = 2008;
    public const SCI_UNDO = 2176;
    public const SCI_REDO = 2011;
    public const SCI_SETSAVEPOINT = 2014;
    public const SCI_GETMODIFY = 2159;
    public const SCI_SETSEL = 2160;
    public const SCI_GOTOLINE = 2024;
    public const SCI_LINEFROMPOSITION = 2166;
    public const SCI_REPLACESEL = 2170;
    public const SCI_GETDIRECTFUNCTION = 2184;
    public const SCI_GETDIRECTPOINTER = 2185;
    public const SCI_SETZOOM = 2373;
    public const SCI_GETZOOM = 2374;
    public const SCI_COLOURISE = 4003;
    public const SCI_SETILEXER = 4033;
    private static array $directPointers = [];
    // -------------------------------------------------------------------------
    // Core Scintilla Export (Scintilla.dll — Scintilla_DirectFunction)
    // -------------------------------------------------------------------------
    /**
    * Calls Scintilla_DirectFunction(sciPtr, iMessage, wParam, lParam) directly.
    */
    public static function directFunction(
    AvisFormContext $DLL,
    mixed $sciDirectPtr,
    int $message,
    mixed $wParam = 0,
    mixed $lParam = 0
    ): mixed {
        return $DLL->exec("Scintilla_DirectFunction($sciDirectPtr, $message, $wParam, $lParam)");
    }
    /**
    * Retrieves and caches the direct Scintilla pointer (SCI_GETDIRECTPOINTER) for an AvisRich HWND.
    */
    public static function getDirectPointer(AvisFormContext $DLL, ?int $hSci = null): mixed {
        $editor = self::resolveEditor($hSci);
        if ($editor === 0) {
            return 0;
        }
        if (!isset(self::$directPointers[$editor])) {
            $ptr = $DLL->exec('SendMessageA(' . $editor . ', ' . self::SCI_GETDIRECTPOINTER . ', 0, 0)');
            if ($ptr !== 0 && $ptr !== null) {
                self::$directPointers[$editor] = $ptr;
            }
        }
        return self::$directPointers[$editor] ?? 0;
    }
    /**
    * Dispatches a Scintilla command via Scintilla_DirectFunction when a direct pointer is available,
    * falling back automatically to SendMessageA on the AvisRich HWND.
    */
    public static function sendDirect(
    AvisFormContext $DLL,
    int $message,
    mixed $wParam = 0,
    mixed $lParam = 0,
    ?int $hSci = null
    ): mixed {
        $editor = self::resolveEditor($hSci);
        if ($editor === 0) {
            return 0;
        }
        $directPtr = self::getDirectPointer($DLL, $editor);
        if ($directPtr !== 0 && $directPtr !== null) {
            return self::directFunction($DLL, $directPtr, $message, $wParam, $lParam);
        }
        return $DLL->exec("SendMessageA($editor, $message, $wParam, $lParam)");
    }
    // -------------------------------------------------------------------------
    // High-Level Editor Navigation & State Helpers for AvisRich
    // -------------------------------------------------------------------------
    public static function gotoLine(AvisFormContext $DLL, int $zeroBasedLine, ?int $hSci = null): void {
        self::sendDirect($DLL, self::SCI_GOTOLINE, $zeroBasedLine, 0, $hSci);
    }
    public static function getCurrentLine(AvisFormContext $DLL, ?int $hSci = null): int {
        $pos = (int)self::sendDirect($DLL, self::SCI_GETCURRENTPOS, 0, 0, $hSci);
        return (int)self::sendDirect($DLL, self::SCI_LINEFROMPOSITION, $pos, 0, $hSci);
    }
    public static function getLength(AvisFormContext $DLL, ?int $hSci = null): int {
        return (int)self::sendDirect($DLL, self::SCI_GETLENGTH, 0, 0, $hSci);
    }
    public static function isModified(AvisFormContext $DLL, ?int $hSci = null): bool {
        return (int)self::sendDirect($DLL, self::SCI_GETMODIFY, 0, 0, $hSci) !== 0;
    }
    public static function setSavePoint(AvisFormContext $DLL, ?int $hSci = null): void {
        self::sendDirect($DLL, self::SCI_SETSAVEPOINT, 0, 0, $hSci);
    }
    public static function undo(AvisFormContext $DLL, ?int $hSci = null): void {
        self::sendDirect($DLL, self::SCI_UNDO, 0, 0, $hSci);
    }
    public static function redo(AvisFormContext $DLL, ?int $hSci = null): void {
        self::sendDirect($DLL, self::SCI_REDO, 0, 0, $hSci);
    }
    public static function setZoom(AvisFormContext $DLL, int $zoomLevel, ?int $hSci = null): void {
        self::sendDirect($DLL, self::SCI_SETZOOM, $zoomLevel, 0, $hSci);
    }
    public static function colouriseAll(AvisFormContext $DLL, ?int $hSci = null): void {
        self::sendDirect($DLL, self::SCI_COLOURISE, 0, -1, $hSci);
    }
    private static function resolveEditor(?int $hSci): int {
        if ($hSci !== null && $hSci !== 0) {
            return $hSci;
        }
        return class_exists('AvisRich') ? AvisRich::getActiveEditor() : 0;
    }
}
