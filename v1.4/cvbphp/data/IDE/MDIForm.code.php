<?php
declare(strict_types=1);


$phpDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'php';
$runDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'runtime';

require_once $phpDir . DIRECTORY_SEPARATOR . 'CvbTrayIcon.php';
require_once $phpDir . DIRECTORY_SEPARATOR . 'CvbMenuFileNav.php';
require_once $phpDir . DIRECTORY_SEPARATOR . 'CvbIdeMenuActions.php';
require_once $runDir . DIRECTORY_SEPARATOR . 'CvbProjectSession.php';
require_once $phpDir . DIRECTORY_SEPARATOR . 'CvbDarkTheme.php';

function MDIForm_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'MDIForm_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function MDIForm_Load(object $DLL, object $form): void
{
    $form->trayIcon = new CvbTrayIcon($form->bridge);
    $pngPath        = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'cvbpng.png';
    $form->trayIcon->install($form->hwndMdiFrame, 'CVBPHP v1.4 - Visual Studio MDI', $pngPath, false);

    if ((int) ($form->hwnd ?? 0) !== 0 && (int) $form->hwnd !== (int) ($form->hwndMdiFrame ?? 0)) {
        $form->bridge->callWin32('user32.dll', 'ShowWindow', array((int) $form->hwnd, 0));
    }

    CvbProjectSession::restoreFullSnapshot($form);

    $hwndFrame  = (int) ($form->hwndMdiFrame ?? $form->hwnd);
    $hwndClient = (int) ($form->hwndMdiClient ?? 0);
    if ($hwndFrame !== 0) {
        $rectPtr = (int) $form->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        $msgPtr  = (int) $form->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(48));

        // Pump initial frame creation messages first
        while ($form->bridge->callWin32('user32.dll', 'PeekMessageA', array($msgPtr, 0, 0, 0, 1)) !== 0) {
            $form->bridge->callWin32('user32.dll', 'TranslateMessage', array($msgPtr));
            $form->bridge->callWin32('user32.dll', 'DispatchMessageA', array($msgPtr));
        }

        // Now pin MDICLIENT strictly to the right of the sidebar + right-aligned tab strip
        if ($hwndClient !== 0) {
            $form->bridge->eventLoop->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
            $form->bridge->callWin32('user32.dll', 'UpdateWindow', array($hwndClient));
        }
        $form->bridge->callWin32('user32.dll', 'UpdateWindow', array($hwndFrame));

        $form->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($msgPtr));
        $form->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
		
		    CvbDarkTheme::applyToIde($form);

    }
}





function MDIForm_Paint(object $DLL, object $form, int $hdc): void
{
}

function MDIForm_Resize(object $DLL, object $form, int $width, int $height): void
{
    $form->properties['ClientWidth']  = $width;
    $form->properties['ClientHeight'] = $height;
}

function MDIForm_Unload(object $DLL, object $form, int &$cancel): void
{
    CvbProjectSession::saveFullSnapshot($form);
    if (isset($form->trayIcon) && $form->trayIcon instanceof CvbTrayIcon) {
        $form->trayIcon->remove();
    }
}

// --- File Menu (1001..1011) ---
function mnuFile_1001_Click(object $DLL, object $form): void
{
    $created = CvbProjectSession::createAndOpenNewProject($form);
    if ($created !== null) {
        CvbWindowBrowser::refreshIcons($form->bridge);
        CvbIdeMenuActions::setFrameStatus($form, 'Created Blank Project: ' . $created->name);
    }
}

function mnuFile_1002_Click(object $DLL, object $form): void
{
    $opened = CvbProjectSession::promptOpenProjectDialog($form);
    if ($opened !== null) {
        CvbWindowBrowser::refreshIcons($form->bridge);
        CvbIdeMenuActions::setFrameStatus($form, 'Opened Project: ' . $opened->name);
    }
}

function mnuFile_1008_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::promptOpenAnyFile($form, false);
}

function mnuFile_1009_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::promptOpenAnyFile($form, true);
}

function mnuFile_1003_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::saveActiveScintillaWindow($form, false);
}

function mnuFile_1004_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::saveActiveScintillaWindow($form, true);
}

function mnuFile_1005_Click(object $DLL, object $form): void
{
    CvbProjectSession::saveFullSnapshot($form);
    CvbIdeMenuActions::setFrameStatus($form, 'Saved Project Snapshot (.cvbf)');
}

function mnuFile_1010_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::closeActiveMdiChild($form);
}

function mnuFile_1011_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::closeAllMdiChildren($form);
}

// --- Edit Find / Replace (2008..2009) ---
function mnuEdit_2008_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::setFrameStatus($form, 'Tip: Right-click any Tree -> Search / Filter');
}

function mnuEdit_2009_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::setFrameStatus($form, 'Edit Replace Ready in Active Scintilla Window');
}

// --- View Menu (3001..3007) ---
function mnuView_3001_Click(object $DLL, object $form): void
{
    $rel  = CvbProjectFileOps::getActiveProjectRelPath();
    $full = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $rel);
    $code = preg_replace('/\.proc\.ini$/i', '.code.php', $full);
    if (is_string($code) && is_file($code)) {
        CvbCodeEditorWindow::openFileWindow($form, $code, 1);
        CvbWindowBrowser::refreshIcons($form->bridge);
    } else {
        CvbIdeMenuActions::setFrameStatus($form, 'No active project code file yet — click File -> New Project.');
    }
}

function mnuView_3002_Click(object $DLL, object $form): void
{
    $rel  = CvbProjectFileOps::getActiveProjectRelPath();
    $full = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $rel);
    if ($rel !== '' && is_file($full)) {
        CvbFormDesignerWindow::openDesignerForIni($form, $full);
        CvbWindowBrowser::refreshIcons($form->bridge);
    } else {
        CvbIdeMenuActions::setFrameStatus($form, 'No active project form yet — click File -> New Project.');
    }
}

function mnuView_3003_Click(object $DLL, object $form): void
{
    CvbMenuFileNav_toggleSidebarBit($form, 0);
}

function mnuView_3004_Click(object $DLL, object $form): void
{
    CvbMenuFileNav_toggleSidebarBit($form, 1);
}

function mnuView_3005_Click(object $DLL, object $form): void
{
    CvbMenuFileNav_toggleSidebarBit($form, 2);
}

function mnuView_3007_Click(object $DLL, object $form): void
{
    CvbMenuFileNav_toggleSidebarBit($form, 3);
}

function mnuView_3006_Click(object $DLL, object $form): void
{
    if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
        $hwndFrame = (int) ($form->hwndMdiFrame ?? $form->hwnd);
        $rectPtr   = (int) $form->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        [$fw, $fh] = $form->bridge->eventLoop->dragSizer->readClientSize($hwndFrame, $rectPtr);
        $form->tabSidebar->setMask(0x0F, $fw, $fh);
        $form->bridge->eventLoop->hitRouter->syncMdiClientToFrame($hwndFrame, (int) ($form->hwndMdiClient ?? 0), $rectPtr, $form);
        $form->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
        CvbProjectSession::saveFullSnapshot($form);
    }
}

function CvbMenuFileNav_toggleSidebarBit(object $form, int $bitIndex): void
{
    if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
        $hwndFrame = (int) ($form->hwndMdiFrame ?? $form->hwnd);
        $rectPtr   = (int) $form->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        [$fw, $fh] = $form->bridge->eventLoop->dragSizer->readClientSize($hwndFrame, $rectPtr);
        $form->tabSidebar->toggleBit($bitIndex, $fw, $fh);
        $form->bridge->eventLoop->hitRouter->syncMdiClientToFrame($hwndFrame, (int) ($form->hwndMdiClient ?? 0), $rectPtr, $form);
        $form->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
        CvbProjectSession::saveFullSnapshot($form);
    }
}

// --- Project Menu (3501..3507) ---
function mnuProject_3501_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::addProjectUnit($form, 'form');
}

function mnuProject_3503_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::addProjectUnit($form, 'module');
}

function mnuProject_3504_Click(object $DLL, object $form): void
{
    CvbMenuFileNav::addProjectUnit($form, 'class');
}

function mnuProject_3507_Click(object $DLL, object $form): void
{
    if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
        $hwndFrame = (int) ($form->hwndMdiFrame ?? $form->hwnd);
        $form->tabSidebar->hydrateAllTrees($hwndFrame, CvbFormDesignerWindow::$activeDesigner);
        CvbIdeMenuActions::setFrameStatus($form, 'Refreshed Project & Repo Trees');
    }
}

// --- Format Menu (3801..3805) ---
function mnuFormat_3801_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleFormatCommand($form, 3801);
}

function mnuFormat_3802_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleFormatCommand($form, 3802);
}

function mnuFormat_3803_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleFormatCommand($form, 3803);
}

function mnuFormat_3804_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleFormatCommand($form, 3804);
}

function mnuFormat_3805_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleFormatCommand($form, 3805);
}

// --- Debug Menu (4501..4505) ---
function mnuDebug_4501_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleDebugCommand($form, 4501);
}

function mnuDebug_4502_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleDebugCommand($form, 4502);
}

function mnuDebug_4503_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleDebugCommand($form, 4503);
}

function mnuDebug_4504_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleDebugCommand($form, 4504);
}

function mnuDebug_4505_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::handleDebugCommand($form, 4505);
}

// --- Run Menu (5001..5004) ---
function mnuRun_5001_Click(object $DLL, object $form): void
{
    CvbProjectSession::saveFullSnapshot($form);
    $launched = CvbProjectRunner::runActiveProjectInMdi($form);
    if ($launched !== null) {
        if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
            $form->tabSidebar->refreshPropertiesForForm($launched);
        }
        CvbWindowBrowser::refreshIcons($form->bridge);
        CvbIdeMenuActions::setFrameStatus($form, "Running [{$launched->name}]");
    } else {
        CvbIdeMenuActions::setFrameStatus($form, 'No active project to run — click File -> New Project.');
    }
}

function mnuRun_5002_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::compileActiveProject($form);
    mnuRun_5001_Click($DLL, $form);
}

function mnuRun_5003_Click(object $DLL, object $form): void
{
    CvbIdeMenuActions::setFrameStatus($form, 'Execution Paused (Break)');
}

function mnuRun_5004_Click(object $DLL, object $form): void
{
    foreach (CvbProjectRunner::$runningChildForms as $child) {
if ($child->hwnd !== 0 && $form->bridge->callWin32('user32.dll', 'IsWindow', array($child->hwnd)) !== 0) {
$child->saveCookie();
$form->bridge->callWin32('user32.dll', 'DestroyWindow', array($child->hwnd));
$child->hwnd = 0;
}
}
CvbProjectRunner::$runningChildForms = array();
CvbWindowBrowser::refreshIcons($form->bridge);
CvbIdeMenuActions::setFrameStatus($form, 'Stopped Running Forms');
}
// --- Tools Menu (5501..5503) ---
function mnuTools_5501_Click(object $DLL, object $form): void
{
CvbIdeMenuActions::handleToolsCommand($form, 5501);
}
function mnuTools_5502_Click(object $DLL, object $form): void
{
CvbIdeMenuActions::handleToolsCommand($form, 5502);
}
function mnuTools_5503_Click(object $DLL, object $form): void
{
CvbIdeMenuActions::handleToolsCommand($form, 5503);
}
// --- Window Menu (4005..4007) ---
function mnuWindow_4005_Click(object $DLL, object $form): void
{
CvbWindowBrowser::openOrRefresh($form);
}
function mnuWindow_4006_Click(object $DLL, object $form): void
{
CvbMenuFileNav::cycleMdiWindow($form, false);
}
function mnuWindow_4007_Click(object $DLL, object $form): void
{
CvbMenuFileNav::cycleMdiWindow($form, true);
}
// --- Help Menu (7001..7002) ---
function mnuHelp_7001_Click(object $DLL, object $form): void
{
$form->bridge->callWin32('user32.dll', 'MessageBoxA', array(
$form->hwndMdiFrame ?: $form->hwnd,
"CVBPHP v1.4 Quick Guide:\r\n- File -> New Project: Creates a blank Form1 (.ini + .code.php)\r\n- Double-click folders in Drive tree to navigate; right-click any tree for context tools\r\n- Double-click Toolbox controls to place onto Form Designer\r\n- Window -> Win 3.1 Window Browser (Ctrl+W) to switch open windows",
'CVBPHP v1.4 Contents',
64,
));
}
function mnuHelp_7002_Click(object $DLL, object $form): void
{
$form->bridge->callWin32('user32.dll', 'MessageBoxA', array(
$form->hwndMdiFrame ?: $form->hwnd,
"CVBPHP v1.4 — Visual Studio / VB6 MDI Environment\r\nZero-FFI Native Win32 + Scintilla (avis_rich.dll) + Window Tracker (avis_tracker.dll)",
'About CVBPHP v1.4',
64,
));
}