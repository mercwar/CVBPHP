<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbIdeEditorHandler.php';
require_once __DIR__ . '\\CvbIdeDesignerHandler.php';
require_once __DIR__ . '\\CvbIdeFileBuildHandler.php';
require_once __DIR__ . '\\CvbIdeConsoleNetHandler.php';

/**
 * CVBPHP v1.4 — Modular Command Router Dispatcher
 * Location: programs\ide\CvbIdeCommandRouter.php
 */
final class CvbIdeCommandRouter
{
    private CvbMdiIde $ide;
    private CvbIdeEditorHandler $editorHandler;
    private CvbIdeDesignerHandler $designerHandler;
    private CvbIdeFileBuildHandler $fileBuildHandler;
    private CvbIdeConsoleNetHandler $consoleNetHandler;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide               = $ide;
        $this->editorHandler     = new CvbIdeEditorHandler($ide);
        $this->designerHandler   = new CvbIdeDesignerHandler($ide);
        $this->fileBuildHandler  = new CvbIdeFileBuildHandler($ide);
        $this->consoleNetHandler = new CvbIdeConsoleNetHandler($ide);

        if ($ide->children->editorMenuBar !== null) {
            $ide->children->editorMenuBar->setCommandCallback(
                fn(int $cmdId) => $this->handleCommand($cmdId, 0)
            );
        }
    }

    public static function menuConst(string $name): int
    {
        $fqn = CvbIdeMenuBuilder::class . '::' . $name;
        return defined($fqn) ? (int) constant($fqn) : -999999;
    }

    public function placeControl(string $vbType, string $caption = ''): void
    {
        $this->designerHandler->placeControl($vbType, $caption);
    }

    public function pollTreeSelections(): void
    {
        $this->designerHandler->pollTreeSelections();
    }

    /**
     * @param array<string, mixed> $control
     */
    public function ensureEventStub(array $control): void
    {
        $this->designerHandler->ensureEventStub($control);
    }

    public function handleCommand(int $ctrlId, int $notify): void
    {
        // System Tray Context Menu Commands (4701 .. 4710)
        if ($ctrlId >= CvbTrayIcon::CTX_TRAY_RESTORE && $ctrlId <= CvbTrayIcon::CTX_TRAY_FIREGEM) {
            $hwndFrame = $this->ide->frameManager->hwndFrame;
            switch ($ctrlId) {
                case CvbTrayIcon::CTX_TRAY_RESTORE:
                    $this->ide->frameManager->restoreAndRedraw();
                    break;
                case CvbTrayIcon::CTX_TRAY_MIN_TRAY:
                    AvisWinCtrl::show($hwndFrame, 0); // SW_HIDE
                    break;
                case CvbTrayIcon::CTX_TRAY_RUN:
                    $this->handleCommand(CvbIdeMenuBuilder::CMD_RUN, 0);
                    break;
                case CvbTrayIcon::CTX_TRAY_SAVE:
                    $this->handleCommand(CvbDesignerTreeDock::CTX_SAVE_FILE, 0);
                    break;
                case CvbTrayIcon::CTX_TRAY_WEBVIEW:
                    $this->ide->frameManager->restoreAndRedraw();
                    $this->ide->children->openWebView($this->ide->docks->hwndMdiClient);
                    break;
                case CvbTrayIcon::CTX_TRAY_ARRANGE:
                    $this->handleCommand(CvbIdeMenuBuilder::CMD_TILE_V, 0);
                    break;
                case CvbTrayIcon::CTX_TRAY_OPEN_DIR:
                    $progDir = dirname(__DIR__);
                    AvisCore::call('shell32.dll', 'ShellExecuteA', 0, 'open', $progDir, '', '', 1);
                    break;
                case CvbTrayIcon::CTX_TRAY_SYMBROWSER:
                    $this->ide->frameManager->restoreAndRedraw();
                    $GLOBALS['AVIS_IDE_HWND']       = $hwndFrame;
                    $GLOBALS['AVIS_MDICLIENT_HWND'] = $this->ide->docks->hwndMdiClient;
                    include dirname(__DIR__) . '\\examples\\symBrowser.avis';
                    break;
                case CvbTrayIcon::CTX_TRAY_FIREGEM:
                    $this->ide->frameManager->restoreAndRedraw();
                    $GLOBALS['AVIS_IDE_HWND']       = $hwndFrame;
                    $GLOBALS['AVIS_MDICLIENT_HWND'] = $this->ide->docks->hwndMdiClient;
                    include dirname(__DIR__) . '\\examples\\fire-gem.avis';
                    break;
                case CvbTrayIcon::CTX_TRAY_EXIT:
                    $this->ide->frameManager->savePlacement();
                    AvisTray::remove();
                    AvisCore::call('user32.dll', 'DestroyWindow', $hwndFrame);
                    AvisCore::call('user32.dll', 'PostQuitMessage', 0);
                    break;
            }
            return;
        }

        // Save window placement before File -> Exit runs
        if ($ctrlId === self::menuConst('CMD_EXIT')) {
            $this->ide->frameManager->savePlacement();
        }

        // Route Property Inspector right-click (NM_RCLICK = -5 or WM_CONTEXTMENU = 123 / 0x007B)
        if ($ctrlId === CvbPropertyTreeDock::TREE_PROPERTIES && ($notify === -5 || $notify === 123 || $notify === 0x007B)) {
            $ctxCmd = $this->ide->docks->propertyTree->showContextMenu($this->ide->frameManager->hwndFrame);
            if ($ctxCmd !== 0) {
                $this->handleCommand($ctxCmd, 0);
            }
            return;
        }

        // Route Designer & Project TreeView right-click
        if ($ctrlId === CvbDesignerTreeDock::TREE_DESIGNER_CTRLS && ($notify === -5 || $notify === 123 || $notify === 0x007B)) {
            $ctxCmd = $this->ide->docks->designerTree->showContextMenu($this->ide->frameManager->hwndFrame);
            if ($ctxCmd !== 0) {
                $this->handleCommand($ctxCmd, 0);
            }
            return;
        }

        if ($this->editorHandler->handle($ctrlId, $notify)) {
            return;
        }

        // Open / focus the Multi-Tab WebView2 Browser MDI Child (CMD_WEB_PREVIEW = 1011)
        if ($ctrlId === CvbIdeMenuBuilder::CMD_WEB_PREVIEW) {
            $this->ide->children->openWebView($this->ide->docks->hwndMdiClient);
            return;
        }

        if ($this->ide->children->webViewChild->handleCommand($ctrlId, $notify)) {
            return;
        }

        $editorAliasMap = array(
            CvbCodeEditorMenuBar::CMD_FILE_SAVE     => self::menuConst('CMD_SAVE'),
            CvbCodeEditorMenuBar::CMD_BUILD_COMPILE => self::menuConst('CMD_SAVE'),
            CvbCodeEditorMenuBar::CMD_BUILD_RUN     => self::menuConst('CMD_RUN'),
        );
        if (isset($editorAliasMap[$ctrlId]) && $editorAliasMap[$ctrlId] !== -999999) {
            $ctrlId = $editorAliasMap[$ctrlId];
        }

        if ($this->designerHandler->handle($ctrlId, $notify)) {
            return;
        }
        if ($this->fileBuildHandler->handle($ctrlId, $notify)) {
            return;
        }
        $this->consoleNetHandler->handle($ctrlId);
    }
}
