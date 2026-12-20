<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbFormDesignerWindow.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbCodeEditorWindow.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowBrowser.php';

class CvbIdeMenuActions
{
    public static bool $controlsLocked = false;

    // Scintilla Marker & Line Messages (ScintillaMessages.h)
    public const SCI_GETCURRENTPOS    = 2008;
    public const SCI_LINEFROMPOSITION = 2166;
    public const SCI_MARKERDEFINE     = 2040;
    public const SCI_MARKERSETBACK    = 2042;
    public const SCI_MARKERADD        = 2043;
    public const SCI_MARKERDELETE     = 2044;
    public const SCI_MARKERDELETEALL  = 2045;
    public const SCI_MARKERGET        = 2046;
    public const SC_MARK_CIRCLE       = 0;

    public static function setFrameStatus(object $ideForm, string $status): void
    {
        $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
        if ($hwndFrame === 0) {
            return;
        }

        // Resolve the true top-level window (GA_ROOT = 2) so SetWindowTextA updates the title bar
        // without triggering StaticWndProc text painting inside the client area
        $hwndRoot = (int) $ideForm->bridge->callWin32('user32.dll', 'GetAncestor', array($hwndFrame, 2));
        $target   = ($hwndRoot !== 0) ? $hwndRoot : $hwndFrame;

        $style = (int) $ideForm->bridge->callWin32('user32.dll', 'GetWindowLongA', array($target, -16));
        if (($style & 0x00C00000) !== 0) { // WS_CAPTION
            $ideForm->bridge->callWin32('user32.dll', 'SetWindowTextA', array(
                $target,
                'CVBPHP v1.4 - Visual Studio MDI  |  ' . $status,
            ));
        }
    }

    /**
     * Format Menu (3801..3805) — aligns, sizes, centers, or locks controls on the active Form Designer
     * and writes updated bounds back to the form's .ini file via avis_fio.dll.
     */
    public static function handleFormatCommand(object $ideForm, int $cmdId): void
    {
        if ($cmdId === 3805) {
            self::$controlsLocked = !self::$controlsLocked;
            self::setFrameStatus($ideForm, self::$controlsLocked ? 'Form Designer Controls: LOCKED' : 'Form Designer Controls: UNLOCKED');
            return;
        }

        $designer = CvbFormDesignerWindow::$activeDesigner;
        if ($designer === null || empty($designer->controls)) {
            self::setFrameStatus($ideForm, 'Open a Form Designer with controls before using Format commands.');
            return;
        }

        if (self::$controlsLocked) {
            self::setFrameStatus($ideForm, 'Controls are Locked (Format -> Lock Controls to unlock).');
            return;
        }

        $ctrlNames = array_keys($designer->controls);
        $first     = $designer->controls[$ctrlNames[0]]['rect'];
        $formSec   = is_array($designer->sections[$designer->name] ?? null) ? $designer->sections[$designer->name] : array();
        $formW     = max(260, (int) ($formSec['ClientWidth'] ?? 460));

        foreach ($ctrlNames as $cName) {
            if (!isset($designer->sections[$cName]) || !is_array($designer->sections[$cName])) {
                continue;
            }
            $r = $designer->controls[$cName]['rect'];

            if ($cmdId === 3801) {
                $designer->sections[$cName]['Left'] = (string) $first['x'];
            } elseif ($cmdId === 3802) {
                $designer->sections[$cName]['Top'] = (string) $first['y'];
            } elseif ($cmdId === 3803) {
                $designer->sections[$cName]['Width']  = (string) $first['w'];
                $designer->sections[$cName]['Height'] = (string) $first['h'];
            } elseif ($cmdId === 3804) {
                $centeredX = max(8, (int) (($formW - (int) $r['w']) / 2));
                $designer->sections[$cName]['Left'] = (string) $centeredX;
            }
        }

        CvbFormDesignerWindow::writeIniViaAvisFio($designer->bridge, $designer->iniPath, $designer->sections);
        CvbFormDesignerWindow::hydrateDesignerControls($designer);
        $designer->bridge->callWin32('user32.dll', 'InvalidateRect', array($designer->hwnd, 0, 1));
        if (isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
            $ideForm->tabSidebar->refreshPropertiesForForm($designer);
        }
        self::setFrameStatus($ideForm, 'Updated Form Layout -> ' . basename($designer->iniPath));
    }

    /**
     * Debug Menu (4501..4505) — toggles red breakpoint circles in active avis_rich.dll Scintilla window.
     */
    public static function handleDebugCommand(object $ideForm, int $cmdId): void
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        $hwndActive = ($hwndClient !== 0)
            ? $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, 0x0229, 0, 0))
            : 0;

        $hwndSci = 0;
        foreach (CvbWindowTracker::$windows as $meta) {
            if ((int) $meta['hwnd'] === $hwndActive && (int) $meta['hwndEditor'] !== 0) {
                $hwndSci = (int) $meta['hwndEditor'];
                break;
            }
        }

        if ($cmdId === 4504 && $hwndSci !== 0) {
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_MARKERDEFINE, 0, self::SC_MARK_CIRCLE));
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_MARKERSETBACK, 0, 0x0000CC));
            $pos  = $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_GETCURRENTPOS, 0, 0));
            $line = $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_LINEFROMPOSITION, $pos, 0));
            $mask = $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_MARKERGET, $line, 0));
            if (($mask & 1) !== 0) {
                $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_MARKERDELETE, $line, 0));
                self::setFrameStatus($ideForm, 'Removed Breakpoint at Line ' . ($line + 1));
            } else {
                $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_MARKERADD, $line, 0));
                self::setFrameStatus($ideForm, 'Set Breakpoint at Line ' . ($line + 1));
            }
            return;
        }

        if ($cmdId === 4505 && $hwndSci !== 0) {
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndSci, self::SCI_MARKERDELETEALL, 0, 0));
            self::setFrameStatus($ideForm, 'Cleared All Breakpoints');
            return;
        }

        $stepLabel = match ($cmdId) {
            4501    => 'Debug: Step Into (F8)',
            4502    => 'Debug: Step Over (Shift+F8)',
            4503    => 'Debug: Step Out (Ctrl+Shift+F8)',
            default => 'Debug Ready',
        };
        self::setFrameStatus($ideForm, $stepLabel);
    }

    /**
     * Tools Menu (5501..5503) — Add Procedure stub, Open Menu Editor (MDIForm.ini), or Options (ide_settings.dat).
     */
    public static function handleToolsCommand(object $ideForm, int $cmdId): void
    {
        $cvbphpDir = dirname(__DIR__);
        if ($cmdId === 5502) {
            $iniPath = $cvbphpDir . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'IDE' . DIRECTORY_SEPARATOR . 'MDIForm.ini';
            $lineMap = CvbFormDesignerWindow::scanIniLineNumbers($iniPath);
            $line    = (int) ($lineMap['MenuBar'] ?? 1);
            CvbCodeEditorWindow::openFileWindow($ideForm, $iniPath, $line);
            CvbWindowBrowser::refreshIcons($ideForm->bridge);
            return;
        }

        if ($cmdId === 5503) {
            $datPath = $cvbphpDir . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'ide_settings.dat';
            if (!is_file($datPath)) {
                file_put_contents($datPath, "active_user_project=\r\n", LOCK_EX);
            }
            CvbCodeEditorWindow::openFileWindow($ideForm, $datPath, 1);
            CvbWindowBrowser::refreshIcons($ideForm->bridge);
            return;
        }

        if ($cmdId === 5501) {
            $rel  = CvbProjectFileOps::getActiveProjectRelPath();
            $full = $cvbphpDir . DIRECTORY_SEPARATOR . str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $rel);
            $code = preg_replace('/\.proc\.ini$/i', '.code.php', $full);
            if (!is_string($code) || !is_file($code)) {
                self::setFrameStatus($ideForm, 'Create or open a project first before adding a procedure.');
                return;
            }
            $fnName = 'CustomProc_' . date('His');
            $stub   = "\r\nfunction {$fnName}(object \$DLL, object \$form): void\r\n{\r\n}\r\n";
            $curr   = (string) @file_get_contents($code);
            $next   = $curr . $stub;
            $ideForm->bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array($code, $next, strlen($next)));
            $lineCount = substr_count($next, "\n") + 1;
            CvbCodeEditorWindow::openFileWindow($ideForm, $code, max(1, $lineCount - 2));
            CvbWindowBrowser::refreshIcons($ideForm->bridge);
            $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
            if (isset($ideForm->tabSidebar)) {
                $ideForm->tabSidebar->hydrateAllTrees($hwndFrame, CvbFormDesignerWindow::$activeDesigner);
            }
        }
    }

    /**
     * Run -> Start With Full Compile (5002): validates PHP syntax across active project files.
     */
    public static function compileActiveProject(object $ideForm): void
    {
        $cvbphpDir = dirname(__DIR__);
        $rel       = CvbProjectFileOps::getActiveProjectRelPath();
        $full      = $cvbphpDir . DIRECTORY_SEPARATOR . str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $rel);
        $projDir   = ($rel !== '' && is_file($full)) ? dirname($full) : ($cvbphpDir . DIRECTORY_SEPARATOR . 'php');

        $errors = array();
$files  = @scandir($projDir) ?: array();
foreach ($files as $entry) {
if (!str_ends_with(strtolower($entry), '.php')) {
continue;
}
$fPath = $projDir . DIRECTORY_SEPARATOR . $entry;
$out   = array();
$rc    = 0;
@exec('php -l ' . escapeshellarg($fPath) . ' 2>&1', $out, $rc);
if ($rc !== 0) {
array_push($errors, $entry . ': ' . implode(' ', $out));
}
}
$hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
if (empty($errors)) {
$ideForm->bridge->callWin32('user32.dll', 'MessageBoxA', array(
$hwndFrame,
'Full Compile Succeeded: 0 syntax errors in ' . basename($projDir),
'CVBPHP Compiler',
64,
));
} else {
$ideForm->bridge->callWin32('user32.dll', 'MessageBoxA', array(
$hwndFrame,
implode("\r\n", $errors),
'CVBPHP Compile Error',
16,
));
}
}
}