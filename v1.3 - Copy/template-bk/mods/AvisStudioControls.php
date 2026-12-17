<?php
class AvisStudioControls {
    private static bool $webMode = false;
    private static int $projectCounter = 1;
    /**
    * Populates the Project & Target Type dropdowns and syncs compiler flags from SQL.
    */
    public static function syncToolbarFromDb(AvisFormContext $DLL): void {
        $hType = (int)($DLL->handles['cmbTargetType'] ?? 0);
        if ($hType > 0) {
            $DLL->exec("SendMessageA($hType, 331, 0, 0)");
            // CB_RESETCONTENT
            $DLL->exec("SendMessageA($hType, 323, 0, \"exe\")");
            // CB_ADDSTRING
            $DLL->exec("SendMessageA($hType, 323, 0, \"dll\")");
            $DLL->exec("SendMessageA($hType, 334, 0, 0)");
            // CB_SETCURSEL
        }
        self::reloadProjectCombo($DLL);
        self::loadActiveProjectSettings($DLL);
    }
    public static function reloadProjectCombo(AvisFormContext $DLL): void {
        $hProj = (int)($DLL->handles['cmbProjects'] ?? 0);
        if ($hProj <= 0) {
            return;
        }
        $DLL->exec("SendMessageA($hProj, 331, 0, 0)");
        // CB_RESETCONTENT
        $projects = AvisSession::listProjects($DLL);
        $active = AvisStudioWorkspace::getActiveProject();
        $selIndex = 0;
        foreach ($projects as $idx => $proj) {
            $name = (string)($proj['project_name'] ?? '');
            if ($name === '') {
                continue;
            }
            $escaped = addslashes($name);
            $DLL->exec("SendMessageA($hProj, 323, 0, \"$escaped\")");
            if ($name === $active) {
                $selIndex = $idx;
            }
        }
        $DLL->exec("SendMessageA($hProj, 334, $selIndex, 0)");
    }
    public static function loadActiveProjectSettings(AvisFormContext $DLL): void {
        $project = AvisStudioWorkspace::getActiveProject();
        $meta = AvisSession::loadProjectMeta($DLL, $project);
        if ($meta === null) {
            return;
        }
        $targetType = strtolower((string)($meta['target_type'] ?? 'exe'));
        $flags = (string)($meta['compiler_flags'] ?? '/nologo /O2 /W3 /MD');
        $libs = (string)($meta['linker_libs'] ?? 'user32.lib kernel32.lib');
        $DLL->setText('txtFlags', $flags);
        $DLL->setText('txtLibs', $libs);
        $hType = (int)($DLL->handles['cmbTargetType'] ?? 0);
        if ($hType > 0) {
            $typeIdx = ($targetType === 'dll') ? 1 : 0;
            $DLL->exec("SendMessageA($hType, 334, $typeIdx, 0)");
        }
    }
    public static function saveToolbarSettingsToDb(AvisFormContext $DLL): void {
        $project = AvisStudioWorkspace::getActiveProject();
        $flags = trim($DLL->getText('txtFlags')) ?: '/nologo /O2 /W3 /MD';
        $libs = trim($DLL->getText('txtLibs')) ?: 'user32.lib kernel32.lib';
        $type = self::getSelectedTargetType($DLL);
        AvisSession::saveProjectMeta($DLL, $project, $type, $flags, $libs);
    }
    public static function getSelectedTargetType(AvisFormContext $DLL): string {
        $hType = (int)($DLL->handles['cmbTargetType'] ?? 0);
        if ($hType <= 0) {
            return 'exe';
        }
        $idx = (int)$DLL->exec("SendMessageA($hType, 327, 0, 0)");
        // CB_GETCURSEL
        return ($idx === 1) ? 'dll' : 'exe';
    }
    public static function onProjectComboChanged(AvisFormContext $DLL): void {
        $hProj = (int)($DLL->handles['cmbProjects'] ?? 0);
        if ($hProj <= 0) {
            return;
        }
        $idx = (int)$DLL->exec("SendMessageA($hProj, 327, 0, 0)");
        $projects = AvisSession::listProjects($DLL);
        $chosen = (string)($projects[$idx]['project_name'] ?? '');
        if ($chosen !== '' && $chosen !== AvisStudioWorkspace::getActiveProject()) {
            $units = AvisSession::loadProjectUnits($DLL, $chosen);
            $firstUnit = (string)($units[0]['unit_name'] ?? 'main.c');
            AvisStudioWorkspace::openUnit($DLL, $chosen, $firstUnit);
            self::loadActiveProjectSettings($DLL);
            AvisStudioConnector::setStatus($DLL, "Switched Project -> {$chosen
        }
        ");
    }
}

public static function createNewProject(AvisFormContext $DLL): void {
    self::$projectCounter++;
    $newProj = 'Project_' . self::$projectCounter;
    $type = self::getSelectedTargetType($DLL);
    $flags = trim($DLL->getText('txtFlags')) ?: '/nologo /O2 /W3 /MD';
    $libs = trim($DLL->getText('txtLibs')) ?: 'user32.lib kernel32.lib';
    $code = ($type === 'dll')
    ? "#include <windows.h>\r\n\r\n__declspec(dllexport) int MatrixEntry(void)\r\n{\r\n return 1;\r\n}\r\n"
    : "#include <windows.h>\r\n\r\nint WINAPI WinMain(HINSTANCE hInst, HINSTANCE hPrev, LPSTR lpCmd, int nShow)\r\n{\r\n MessageBoxA(NULL, \"Hello from {$newProj
}

!\", \"CVBPHP\", 64);\r\n return 0;\r\n}\r\n";
AvisSession::saveProjectMeta($DLL, $newProj, $type, $flags, $libs);
AvisSession::saveProjectUnit($DLL, $newProj, 'main.c', $code, 'cpp');
self::reloadProjectCombo($DLL);
AvisStudioWorkspace::refreshTree($DLL);
AvisStudioWorkspace::openUnit($DLL, $newProj, 'main.c');
AvisStudioConnector::appendLog($DLL, "[SQL] Created project '{$newProj
}

' ({$type
}

)");
}

public static function toggleWebView(AvisFormContext $DLL): void {
    $hSci = AvisRich::getActiveEditor();
    self::$webMode = !self::$webMode;
    if (self::$webMode) {
        if ($hSci > 0) {
            $DLL->exec("ShowWindow($hSci, 0)");
            // SW_HIDE
        }
        if (AvisWv2::isReady($DLL)) {
            AvisWv2::attach($DLL);
            AvisWv2::resize($DLL, 278, 74, 1062, 508);
            $stats = AvisMatrix::statTrackers($DLL);
            $html = '<html><body style="background:#18181b;color:#e4e4e7;font-family:Consolas,monospace;padding:16px;">'
            . '<h2 style="color:#38bdf8;">CVBPHP Hi-Low GUID Matrix Live Inspector</h2>'
            . '<pre>' . htmlspecialchars(json_encode($stats, JSON_PRETTY_PRINT)) . '</pre>'
            . '</body></html>';
            AvisWv2::navigateHtml($DLL, $html);
            $DLL->setText('btnToggleWeb', 'Scintilla');
            AvisStudioConnector::setStatus($DLL, 'WebView2 Live Matrix Inspector Active');
        }
    }
    else {
        AvisWv2::shutdown($DLL);
        if ($hSci > 0) {
            $DLL->exec("ShowWindow($hSci, 5)");
            // SW_SHOW
        }
        $DLL->setText('btnToggleWeb', 'WebView2');
        AvisStudioConnector::setStatus($DLL, 'Scintilla Code Editor Active');
    }
}

public static function evalActiveInPhp(AvisFormContext $DLL): void {
    $project = AvisStudioWorkspace::getActiveProject();
    $unit = AvisStudioWorkspace::getActiveUnit();
    AvisStudioWorkspace::saveCurrentUnit($DLL);
    $out = AvisPhp::evalSessionUnit($DLL, $project, $unit);
    AvisStudioConnector::appendLog($DLL, "[AVIS_PHP] Executed {$project
}

/{$unit
}

:");
AvisStudioConnector::appendLog($DLL, $out !== '' ? $out : '(no output)');
}

public static function clearLog(AvisFormContext $DLL): void {
    $DLL->setText('txtBuildLog', '');
}

}
