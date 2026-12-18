<?php
class AvisStudioWorkspace {
    private static string $activeProject = 'HelloMatrix';
    private static string $activeUnit = 'main.c';
    private static int $lastTreeItem = 0;
    private static int $lastTabSel = -1;
    public static function initDefaultProject(AvisFormContext $DLL): void {
        if (empty(AvisSession::listProjects($DLL))) {
            AvisSession::saveProjectMeta($DLL, 'HelloMatrix', 'exe', '/nologo /O2 /W3 /MD', 'user32.lib');
            AvisSession::saveProjectUnit(
            $DLL,
            'HelloMatrix',
            'main.c',
            "#include <windows.h>\r\n\r\nint WINAPI WinMain(HINSTANCE hInst, HINSTANCE hPrev, LPSTR lpCmd, int nShow)\r\n{\r\n MessageBoxA(NULL, \"Compiled via CVBPHP Hi-Low GUID Matrix!\", \"MSVC x64 Studio\", 64);\r\n return 0;\r\n}\r\n",
            'cpp'
            );
        }
    }
    public static function pollSelections(AvisFormContext $DLL): void {
        $hTree = AvisTree::getActiveTree();
        if ($hTree !== 0) {
            $sel = AvisTree::getSelectedItem($DLL, $hTree);
            if ($sel !== 0 && $sel !== self::$lastTreeItem) {
                self::$lastTreeItem = $sel;
                $routed = AvisTreeRouter::handleSelection($DLL, $hTree);
                if (!empty($routed['handled']) && ($routed['kind'] ?? '') === 'db_unit') {
                    self::$activeProject = $routed['project'];
                    self::$activeUnit = $routed['unit'];
                    AvisStudioConnector::setStatus($DLL, "Editing SQL Unit: {$routed['project']
                }
                /{$routed['unit']
            }
            ");
        }
    }
}

$hTab = AvisTab::getTabControlHwnd();
if ($hTab !== 0 && AvisTab::getCount($DLL, $hTab) > 0) {
    $curTab = AvisTab::getCurSel($DLL, $hTab);
    if ($curTab >= 0 && $curTab !== self::$lastTabSel) {
        self::$lastTabSel = $curTab;
        $tabPath = AvisTab::getTabPath($DLL, $curTab, 1024, $hTab);
        if (str_starts_with($tabPath, 'db://')) {
            $parts = explode('/', substr($tabPath, 5), 2);
            if (count($parts) === 2 && ($parts[0] !== self::$activeProject || $parts[1] !== self::$activeUnit)) {
                self::openUnit($DLL, $parts[0], $parts[1]);
            }
        }
    }
}

}

public static function openUnit(AvisFormContext $DLL, string $projectName, string $unitName): void {
    self::$activeProject = $projectName;
    self::$activeUnit = $unitName;
    AvisRich::openUnitFromSessionDb($DLL, $projectName, $unitName);
    $lexer = AvisRich::detectLexer($unitName);
    AvisLexilla::applyLexerToRich($DLL, $lexer);
}

public static function saveCurrentUnit(AvisFormContext $DLL): void {
    $ok = AvisRich::saveEditorToSessionDb($DLL, self::$activeProject, self::$activeUnit);
    if ($ok) {
        AvisScintilla::setSavePoint($DLL);
        AvisStudioConnector::setStatus($DLL, "Saved to SQL: {$self::$activeProject
    }
    /{$self::$activeUnit
}

");
AvisStudioConnector::appendLog($DLL, "[SQL] Saved unit '{$self::$activeUnit
}

' in project '{$self::$activeProject
}

'.");
}

}

public static function createNewUnit(AvisFormContext $DLL): void {
    $unitName = 'unit_' . (count(AvisSession::loadProjectUnits($DLL, self::$activeProject)) + 1) . '.cpp';
    $template = "#include <windows.h>\r\n\r\nvoid InitModule(void)\r\n{\r\n}\r\n";
    AvisSession::saveProjectUnit($DLL, self::$activeProject, $unitName, $template, 'cpp');
    self::refreshTree($DLL);
    self::openUnit($DLL, self::$activeProject, $unitName);
    AvisStudioConnector::appendLog($DLL, "[SQL] Created new unit: {$unitName
}

");
}

public static function closeActiveTab(AvisFormContext $DLL): void {
    $hTab = AvisTab::getTabControlHwnd();
    if ($hTab !== 0 && AvisTab::getCount($DLL, $hTab) > 0) {
        $idx = AvisTab::getCurSel($DLL, $hTab);
        if ($idx >= 0) {
            AvisTab::removeTab($DLL, $idx, $hTab);
            self::$lastTabSel = -1;
            self::refreshTree($DLL);
        }
    }
}

public static function refreshTree(AvisFormContext $DLL): void {
    AvisTreeLoader::populateFromSessionDb($DLL, true);
    AvisTreeLoader::appendTrackedObjectsBranch($DLL);
}

public static function getActiveProject(): string {
    return self::$activeProject;
}

public static function getActiveUnit(): string {
    return self::$activeUnit;
}

}
