<?php
class AvisRich {
    private static int $activeEditorHwnd = 0;
    private static array $editors = [];
    // -------------------------------------------------------------------------
    // Core Scintilla & Lexer Exports (avis_rich.dll — 10 Unique Exports)
    // -------------------------------------------------------------------------
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisRich_IsReady()') !== 0;
    }
    public static function create(
    AvisFormContext $DLL,
    int $controlId,
    int $x,
    int $y,
    int $width,
    int $height,
    string $lexerName = 'cpp',
    bool $darkTheme = true,
    int $fontSizePt = 11,
    bool $showLineNumbers = true,
    ?int $parentHwnd = null
    ): int {
        $parent = $parentHwnd ?? (int)$DLL->win->hwnd;
        if ($parent <= 0 || !self::isReady($DLL)) {
            if (class_exists('CYHYBox')) {
                CYHYBox::showReportW(
                $DLL,
                'CYHY Scintilla Error',
                __FILE__,
                __LINE__,
                'AvisRich_IsReady() is false or parent HWND is invalid.'
                );
            }
            return 0;
        }
        $eLexer = addslashes($lexerName);
        $hSci = (int)$DLL->exec(
        "AvisRich_CreateW($parent, $controlId, $x, $y, $width, $height, \"$eLexer\")"
        );
        if ($hSci !== 0) {
            self::$activeEditorHwnd = $hSci;
            self::$editors[$hSci] = [
            'hwnd' => $hSci,
            'controlId' => $controlId,
            'lexer' => $lexerName,
            ];
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_WINS, $controlId, 64);
            }
            if ($darkTheme) {
                self::applyDarkTheme($DLL, $fontSizePt, $showLineNumbers, $hSci);
            }
        }
        return $hSci;
    }
    public static function setLexer(AvisFormContext $DLL, string $lexerName, ?int $hSci = null): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return false;
        }
        $eLexer = addslashes($lexerName);
        $ok = (int)$DLL->exec("AvisRich_SetLexerW($editor, \"$eLexer\")") !== 0;
        if ($ok && isset(self::$editors[$editor])) {
            self::$editors[$editor]['lexer'] = $lexerName;
        }
        return $ok;
    }
    public static function applyDarkTheme(
    AvisFormContext $DLL,
    int $fontSizePt = 11,
    bool $showLineNumbers = true,
    ?int $hSci = null
    ): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return false;
        }
        $lineFlag = $showLineNumbers ? 1 : 0;
        return (int)$DLL->exec("AvisRich_ApplyDarkTheme($editor, $fontSizePt, $lineFlag)") !== 0;
    }
    public static function setText(AvisFormContext $DLL, string $text, ?int $hSci = null): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return false;
        }
        $eText = addslashes($text);
        return (int)$DLL->exec("AvisRich_SetTextW($editor, \"$eText\")") !== 0;
    }
    public static function appendText(AvisFormContext $DLL, string $text, ?int $hSci = null): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return false;
        }
        $eText = addslashes($text);
        return (int)$DLL->exec("AvisRich_AppendTextW($editor, \"$eText\")") !== 0;
    }
    public static function getText(AvisFormContext $DLL, int $maxChars = 262144, ?int $hSci = null): string {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return '';
        }
        return (string)$DLL->exec("AvisRich_GetTextW($editor, $maxChars)");
    }
    public static function clear(AvisFormContext $DLL, ?int $hSci = null): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return false;
        }
        return (int)$DLL->exec("AvisRich_Clear($editor)") !== 0;
    }
    public static function setReadOnly(AvisFormContext $DLL, bool $readOnly, ?int $hSci = null): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return false;
        }
        $flag = $readOnly ? 1 : 0;
        return (int)$DLL->exec("AvisRich_SetReadOnly($editor, $flag)") !== 0;
    }
    public static function resize(
    AvisFormContext $DLL,
    int $x,
    int $y,
    int $width,
    int $height,
    ?int $hSci = null
    ): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0) {
            return false;
        }
        return (int)$DLL->exec("AvisRich_Resize($editor, $x, $y, $width, $height)") !== 0;
    }
    // -------------------------------------------------------------------------
    // Lexer Resolution & Database / Tab Integration Helpers
    // -------------------------------------------------------------------------
    /**
    * Maps a filename or unit type to the appropriate Scintilla lexer ("cpp", "php", "null").
    */
    public static function detectLexer(string $fileOrUnitName): string {
        $ext = strtolower(pathinfo($fileOrUnitName, PATHINFO_EXTENSION));
        return match ($ext) {
            'c', 'cc', 'cpp', 'cxx', 'h', 'hpp', 'hxx', 'rc', 'def' => 'cpp',
            'php', 'avis' => 'php',
            default => 'null',
        }
        ;
    }
    /**
    * Loads a code unit from AvisSession SQL storage into Scintilla, sets its lexer,
    * and opens or selects its corresponding tab in AvisTab.
    */
    public static function openUnitFromSessionDb(
    AvisFormContext $DLL,
    string $projectName,
    string $unitName,
    ?int $hSci = null
    ): bool {
        $editor = $hSci ?? self::$activeEditorHwnd;
        if ($editor === 0 || !class_exists('AvisSession')) {
            return false;
        }
        $units = AvisSession::loadProjectUnits($DLL, $projectName);
        $matched = null;
        foreach ($units as $unit) {
            if (($unit['unit_name'] ?? '') === $unitName) {
                $matched = $unit;
                break;
            }
        }
        if ($matched === null) {
            return false;
        }
        $lexer = self::detectLexer($unitName);
        self::setLexer($DLL, $lexer, $editor);
        self::setReadOnly($DLL, false, $editor);
        self::setText($DLL, (string)($matched['source_code'] ?? ''), $editor);
        if (class_exists('AvisTab') && AvisTab::getTabControlHwnd() !== 0) {
            $virtualPath = "db://{$projectName
        }
        /{$unitName
    }
    ";
    $existing = AvisTab::findByPath($DLL, $virtualPath);
    if ($existing >= 0) {
        AvisTab::setCurSel($DLL, $existing);
    }
    else {
        $idx = AvisTab::addTab($DLL, $unitName, $virtualPath, $editor);
        if ($idx >= 0) {
            AvisTab::setCurSel($DLL, $idx);
        }
    }
}

return true;
}

/**
* Saves the current Scintilla editor text back into AvisSession SQL storage.
*/
public static function saveEditorToSessionDb(
AvisFormContext $DLL,
string $projectName,
string $unitName,
?int $hSci = null
): bool {
    $editor = $hSci ?? self::$activeEditorHwnd;
    if ($editor === 0 || !class_exists('AvisSession')) {
        return false;
    }
    $sourceCode = self::getText($DLL, 262144, $editor);
    $unitType = strtolower(pathinfo($unitName, PATHINFO_EXTENSION)) ?: 'cpp';
    return AvisSession::saveProjectUnit($DLL, $projectName, $unitName, $sourceCode, $unitType);
}

public static function setActiveEditor(int $hSci): void {
    self::$activeEditorHwnd = $hSci;
}

public static function getActiveEditor(): int {
    return self::$activeEditorHwnd;
}

public static function getEditors(): array {
    return self::$editors;
}

}
