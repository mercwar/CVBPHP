<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTreeContextActions.php';

class CvbWin32NotifyRouter
{
    public const NM_CLICK        = -2;
    public const NM_DBLCLK       = -3;
    public const NM_RCLICK       = -5;
    public const TCN_SELCHANGE   = -551;
    public const TVN_SELCHANGEDA = -402;
    public const TVN_SELCHANGEDW = -451;

    public const TVM_EXPAND      = 0x1102;
    public const TVE_TOGGLE      = 0x0003;
    public const TVM_GETNEXTITEM = 0x110A;
    public const TVGN_CARET      = 0x0009;
    public const TVM_SELECTITEM  = 0x110B;
    public const TVM_HITTEST     = 0x1111;

    public static ?CvbTreeEngine $lastContextPanel = null;
    public static ?CvbTreeNode $lastContextNode = null;

    private CvbWin32Bridge $bridge;
    private CvbWindowDragSizer $dragSizer;
    private CvbWin32HitRouter $hitRouter;

    public function __construct(
        CvbWin32Bridge $bridge,
        CvbWindowDragSizer $dragSizer,
        CvbWin32HitRouter $hitRouter
    ) {
        $this->bridge    = $bridge;
        $this->dragSizer = $dragSizer;
        $this->hitRouter = $hitRouter;
    }

    public function selectTreeItemAtCursor(CvbTreeEngine $panel, int $ptX, int $ptY): void
    {
        if ($panel->hTree === 0) {
            return;
        }
        $htPtr = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(24));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($htPtr, 24));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($htPtr, 0, $ptX));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($htPtr, 4, $ptY));
        $this->bridge->callWin32('user32.dll', 'ScreenToClient', array($panel->hTree, $htPtr));

        $hHit = $this->bridge->callWin32('user32.dll', 'SendMessageA', array($panel->hTree, self::TVM_HITTEST, 0, $htPtr));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($htPtr));

        if ($hHit !== 0) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', array($panel->hTree, self::TVM_SELECTITEM, self::TVGN_CARET, $hHit));
        }
    }

    public function handleTreeRightClickAtCursor(object $form, CvbTreeEngine $panel, int $ptX, int $ptY): bool
    {
        $this->selectTreeItemAtCursor($panel, $ptX, $ptY);
        self::$lastContextPanel = $panel;
        self::$lastContextNode  = $panel->getSelectedNode();

        return CvbTreeContextActions::handleTreeRightClick($form, $panel, $ptX, $ptY);
    }

    public function handleTreeDoubleClickAtCursor(object $form, CvbTreeEngine $panel, int $ptX, int $ptY): bool
    {
        $this->selectTreeItemAtCursor($panel, $ptX, $ptY);
        return $this->handleTreeDoubleClick($form, $panel);
    }

    public function handleTreeDoubleClick(object $form, CvbTreeEngine $panel): bool
    {
        $node = $panel->getSelectedNode();
        if ($node === null) {
            return false;
        }

        $isDirNode = ($node->kind === CvbTreeNode::KIND_FOLDER)
            || ($node->kind === CvbTreeNode::KIND_PROJECT)
            || ($node->filePath !== '' && is_dir($node->filePath));

        // 1. Folder Navigation in the Repo Drive Tree (drill into subfolder or '..' parent)
        if ($isDirNode && $panel->panelKey === 'drive' && $node->filePath !== '' && is_dir($node->filePath)) {
            $targetDir = realpath($node->filePath) ?: $node->filePath;
            $newRoot   = CvbTreeBuilder::buildRepoDriveTree($targetDir, 4);

            $parentDir = dirname($targetDir);
            if ($parentDir !== '' && $parentDir !== $targetDir && is_dir($parentDir)) {
                $upNode = new CvbTreeNode(
                    'dir_up_' . md5($parentDir),
                    '.. [Up to ' . (basename($parentDir) ?: $parentDir) . ']',
                    CvbTreeNode::KIND_FOLDER,
                    $parentDir
                );
                array_unshift($newRoot->children, $upNode);
            }

            $panel->renderNodeTree($newRoot);
            $this->bridge->pushControlTextToWin32($form, 'lblActiveDoc', '[drive] ' . $targetDir);
            return true;
        }

        // 2. Folder / Project Expand-Collapse in Project & Properties Trees
        if ($isDirNode) {
            $node->expanded = !$node->expanded;
            if ($panel->hTree !== 0) {
                $hItem = $this->bridge->callWin32('user32.dll', 'SendMessageA', array($panel->hTree, self::TVM_GETNEXTITEM, self::TVGN_CARET, 0));
                if ($hItem !== 0) {
                    $this->bridge->callWin32('user32.dll', 'SendMessageA', array($panel->hTree, self::TVM_EXPAND, self::TVE_TOGGLE, $hItem));
                }
            }
            return true;
        }

        // 3. Toolbox item double-click -> place control on active Form Designer
        if ($panel->panelKey === 'toolbox' && isset($node->meta['control_type'])) {
            CvbFormDesignerWindow::placeToolOnActiveDesigner($form, (string) $node->meta['control_type']);
            return true;
        }

        // 4. Property node double-click -> jump straight to property line in .ini
        if ($panel->panelKey === 'properties') {
            CvbTreeCommandHandlers::gotoSelectedPropertyLine($form, $node);
            return true;
        }

        // 5. File / CTags symbol double-click -> open individual avis_rich.dll MDI window
        if ($node->filePath !== '' && is_file($node->filePath)) {
            CvbCodeEditorWindow::openFileWindow($form, $node->filePath, $node->line);
            CvbWindowBrowser::refreshIcons($this->bridge);
            return true;
        }

        return false;
    }

    public function handleNotify(
        object $form,
        int $hwndFrame,
        int $hwndClient,
        int $msgHwnd,
        int $nmhdrPtr,
        int $ptX,
        int $ptY,
        int $rectPtr
    ): bool {
        $hwndFrom = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', array($nmhdrPtr, 0));
        $idFrom   = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI64', array($nmhdrPtr, 8));
        $code     = $this->dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($nmhdrPtr, 16)));

        // Win 3.1 Window Browser Icon Double-Click
        if (CvbWindowBrowser::$hwndListView !== 0 && $hwndFrom === CvbWindowBrowser::$hwndListView && $code === self::NM_DBLCLK) {
            return CvbWindowBrowser::activateSelectedIcon($this->bridge, $hwndClient);
        }

        if ($msgHwnd !== $hwndFrame || !isset($form->tabSidebar) || !($form->tabSidebar instanceof CvbTabDockSidebar)) {
            return false;
        }

        $sidebar = $form->tabSidebar;

        // 1. 4-Bit Tab Control Toggle
        if (($hwndFrom === $sidebar->hTab || $idFrom === $sidebar->tabCtrlId) && ($code === self::TCN_SELCHANGE || $code === self::NM_CLICK)) {
            [$fw, $fh] = $this->dragSizer->readClientSize($hwndFrame, $rectPtr);
            if ($sidebar->toggleFromCursor($ptX, $ptY, $fw, $fh)) {
                $this->hitRouter->syncMdiClientToFrame($hwndFrame, $hwndClient, $rectPtr, $form);
                if (class_exists('CvbProjectSession')) {
                    CvbProjectSession::saveFullSnapshot($form);
                }
                return true;
            }
        }

        // 2. Right-Click Context Menu on any of the 4 Trees (NM_RCLICK = -5)
        if ($code === self::NM_RCLICK) {
            foreach ($sidebar->panels as $panel) {
                if ($hwndFrom === $panel->hTree) {
                    return $this->handleTreeRightClickAtCursor($form, $panel, $ptX, $ptY);
                }
            }
        }

        // 3. Double-Click on a Tree Node (NM_DBLCLK = -3)
        if ($code === self::NM_DBLCLK) {
            foreach ($sidebar->panels as $panel) {
                if ($hwndFrom === $panel->hTree) {
                    return $this->handleTreeDoubleClick($form, $panel);
                }
            }
        }

        // 4. Single-Click Selection on a Tree Node -> Update status bar
        if ($code === self::TVN_SELCHANGEDA || $code === self::TVN_SELCHANGEDW) {
            foreach ($sidebar->panels as $panel) {
                if ($hwndFrom === $panel->hTree) {
                    $node = $panel->getSelectedNode();
                    if ($node !== null) {
                        $loc = ($node->line > 0) ? " (:{$node->line})" : '';
                        $this->bridge->pushControlTextToWin32($form, 'lblActiveDoc', '[' . $panel->panelKey . '] ' . $node->label . $loc);
                    }
                    return true;
                }
            }
        }

        return false;
    }
}
