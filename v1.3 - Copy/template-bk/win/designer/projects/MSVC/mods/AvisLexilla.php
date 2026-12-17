<?php
class AvisLexilla {
    private static array $trackedLexers = [];
    private static int $lexerSlotCounter = 800;
    // -------------------------------------------------------------------------
    // Core Lexilla Exports (Lexilla.dll — 8 Exports)
    // -------------------------------------------------------------------------
    public static function getLexerCount(AvisFormContext $DLL): int {
        return (int)$DLL->exec('GetLexerCount()');
    }
    public static function getLexerName(AvisFormContext $DLL, int $index, int $bufLength = 128): string {
        return (string)$DLL->exec("GetLexerName($index, $bufLength)");
    }
    public static function getLexerFactory(AvisFormContext $DLL, int $index): mixed {
        return $DLL->exec("GetLexerFactory($index)");
    }
    public static function createLexer(AvisFormContext $DLL, string $lexerName): mixed {
        $eName = addslashes($lexerName);
        $pLexer = $DLL->exec("CreateLexer(\"$eName\")");
        if ($pLexer !== 0 && $pLexer !== null) {
            $slotId = self::$lexerSlotCounter++;
            if (class_exists('AvisTracker')) {
                AvisTracker::letEx($DLL, AvisTracker::NS_MODS, $slotId, 64);
            }
            self::$trackedLexers[$lexerName . ':' . $slotId] = [
            'slotId' => $slotId,
            'lexerName' => $lexerName,
            'pointer' => $pLexer,
            ];
        }
        elseif (class_exists('CYHYBox')) {
            CYHYBox::showReportW(
            $DLL,
            'CYHY Lexilla Error',
            __FILE__,
            __LINE__,
            "CreateLexer(\"{$lexerName
        }
        \") returned null."
        );
    }
    return $pLexer;
}

public static function lexerNameFromId(AvisFormContext $DLL, int $identifier): string {
    return (string)$DLL->exec("LexerNameFromID($identifier)");
}

public static function getLibraryPropertyNames(AvisFormContext $DLL): string {
    return (string)$DLL->exec('GetLibraryPropertyNames()');
}

public static function setLibraryProperty(AvisFormContext $DLL, string $key, string $value): void {
    $eKey = addslashes($key);
    $eVal = addslashes($value);
    $DLL->exec("SetLibraryProperty(\"$eKey\", \"$eVal\")");
}

public static function getNameSpace(AvisFormContext $DLL): string {
    return (string)$DLL->exec('GetNameSpace()');
}

// -------------------------------------------------------------------------
// High-Level Discovery & AvisRich / Scintilla Binding Helpers
// -------------------------------------------------------------------------
/**
* Enumerates all available lexer names compiled into Lexilla.dll.
*/
public static function listAvailableLexers(AvisFormContext $DLL): array {
    $count = self::getLexerCount($DLL);
    $names = [];
    for ($i = 0;
    $i < $count;
    $i++) {
        $name = trim(self::getLexerName($DLL, $i, 128));
        if ($name !== '') {
            $names[] = $name;
        }
    }
    return $names;
}

/**
* Creates a native Lexilla ILexer5* instance and attaches it to an AvisRich editor
* via SCI_SETILEXER (4033), with automatic fallback to AvisRich::setLexer().
*/
public static function applyLexerToRich(
AvisFormContext $DLL,
string $lexerName,
?int $hSci = null
): bool {
    $editor = $hSci ?? (class_exists('AvisRich') ? AvisRich::getActiveEditor() : 0);
    if ($editor === 0) {
        return false;
    }
    // Enable standard C++/PHP folding properties in Lexilla
    self::setLibraryProperty($DLL, 'fold', '1');
    self::setLibraryProperty($DLL, 'fold.compact', '0');
    $pLexer = self::createLexer($DLL, $lexerName);
    if ($pLexer !== 0 && $pLexer !== null && class_exists('AvisScintilla')) {
        AvisScintilla::sendDirect($DLL, AvisScintilla::SCI_SETILEXER, 0, $pLexer, $editor);
        AvisScintilla::sendDirect($DLL, AvisScintilla::SCI_COLOURISE, 0, -1, $editor);
    }
    if (class_exists('AvisRich')) {
        return AvisRich::setLexer($DLL, $lexerName, $editor);
    }
    return $pLexer !== 0 && $pLexer !== null;
}

public static function getTrackedLexers(): array {
    return self::$trackedLexers;
}

}
