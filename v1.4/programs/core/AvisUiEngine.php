<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Unified Win32, Tab, TreeView, RichEdit/Scintilla & Tracker Engine
 * Location: programs\core\AvisUiEngine.php
 */
final class AvisUiEngine
{
    private AvisDllMatrix $matrix;

    public function __construct(AvisDllMatrix $matrix)
    {
        $this->matrix = $matrix;
    }

    /* =====================================================================
     * Base Windows & Common Controls (avis_winctrl.dll)
     * ===================================================================== */

    public function createWindow(
        int $hParent,
        int $ctrlId,
        string $title,
        int $x,
        int $y,
        int $w,
        int $h,
        int $style = 0x10CF0000,
        int $exStyle = 0
    ): int {
        return $this->matrix->invoke(
            'avis_winctrl.dll',
            'AvisWinCtrl_CreateWindowA',
            $hParent,
            $ctrlId,
            $title,
            $x,
            $y,
            $w,
            $h,
            $style,
            $exStyle
        );
    }

    public function createControl(
        int $hParent,
        string $type,
        int $ctrlId,
        string $text,
        int $x,
        int $y,
        int $w,
        int $h,
        int $extraStyle = 0
    ): int {
        return $this->matrix->invoke(
            'avis_winctrl.dll',
            'AvisWinCtrl_CreateControlA',
            $hParent,
            $type,
            $ctrlId,
            $text,
            $x,
            $y,
            $w,
            $h,
            $extraStyle
        );
    }

    public function setBounds(int $hWnd, int $x, int $y, int $w, int $h): void
    {
        if ($hWnd !== 0) {
            $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_SetBounds', $hWnd, $x, $y, $w, $h);
        }
    }

    public function show(int $hWnd, int $showCmd = 5): void
    {
        if ($hWnd !== 0) {
            $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_Show', $hWnd, $showCmd);
        }
    }

    public function destroy(int $hWnd): void
    {
        if ($hWnd !== 0) {
            $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_Destroy', $hWnd);
        }
    }

    public function setText(int $hWnd, string $text): void
    {
        if ($hWnd !== 0) {
            $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_SetTextA', $hWnd, $text);
        }
    }

    public function getText(int $hWnd, int $maxBytes = 65536): string
    {
        if ($hWnd === 0) {
            return '';
        }
        $buf = $this->matrix->alloc($maxBytes);
        if ($buf === 0) {
            return '';
        }
        try {
            $len = (int) $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_GetTextA', $hWnd, $buf, $maxBytes);
            return $len > 0 ? $this->matrix->readUtf8($buf, $maxBytes) : '';
        } finally {
            $this->matrix->freeMem($buf);
        }
    }

    public function addItem(int $hCtrl, string $item): int
    {
        return (int) $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_AddItemA', $hCtrl, $item);
    }

    public function clearItems(int $hCtrl): void
    {
        $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_ClearItems', $hCtrl);
    }

    public function getSelIndex(int $hCtrl): int
    {
        return (int) $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_GetSelIndex', $hCtrl);
    }

    public function setSelIndex(int $hCtrl, int $index): void
    {
        $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_SetSelIndex', $hCtrl, $index);
    }

    public function pumpMessages(int $hMdiClient = 0, int $maxMessages = 64): int
    {
        return (int) $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_PumpMessages', $hMdiClient, $maxMessages);
    }

    /**
     * @return array{ctrlId: int, notifyCode: int}|null
     */
    public function popCommand(int $hWnd): ?array
    {
        $ptr = $this->matrix->alloc(8);
        if ($ptr === 0) {
            return null;
        }
        try {
            $ok = (int) $this->matrix->call('avis_winctrl.dll', 'AvisWinCtrl_PopLastCommand', $hWnd, $ptr, $ptr + 4);
            if ($ok === 0) {
                return null;
            }
            return [
                'ctrlId'     => $this->matrix->readI32($ptr, 0),
                'notifyCode' => $this->matrix->readI32($ptr, 4),
            ];
        } finally {
            $this->matrix->freeMem($ptr);
        }
    }

    /* =====================================================================
     * Center Tab Control (avis_tab.dll + avis_tracker.dll)
     * ===================================================================== */

    public function createTabControl(int $hParent, int $ctrlId, int $x, int $y, int $w, int $h): int
    {
        if ($this->matrix->isOnline('avis_tab.dll')) {
            $hTab = (int) $this->matrix->invoke('avis_tab.dll', 'AvisTab_CreateA', $hParent, $ctrlId, $x, $y, $w, $h);
            if ($hTab !== 0) {
                $this->trackGuid('IDE_CENTER_TAB', $hTab);
                return $hTab;
            }
        }
        $hFallback = $this->createControl($hParent, 'SysTabControl32', $ctrlId, '', $x, $y, $w, $h, 0);
        $this->trackGuid('IDE_CENTER_TAB', $hFallback);
        return $hFallback;
    }

    public function addTab(int $hTab, int $index, string $caption): void
    {
        if ($hTab === 0) {
            return;
        }
        if ($this->matrix->isOnline('avis_tab.dll')) {
            $rc = $this->matrix->call('avis_tab.dll', 'AvisTab_AddTabA', $hTab, $index, $caption);
            if ($rc !== false) {
                return;
            }
        }
        $this->addItem($hTab, $caption);
    }

    public function getActiveTab(int $hTab): int
    {
        if ($hTab === 0) {
            return 0;
        }
        if ($this->matrix->isOnline('avis_tab.dll')) {
            $idx = $this->matrix->call('avis_tab.dll', 'AvisTab_GetSelected', $hTab);
            if ($idx !== false) {
                return (int) $idx;
            }
        }
        // TCM_GETCURSEL = 0x130B
        return (int) $this->matrix->win32('SendMessageA', $hTab, 0x130B, 0, 0);
    }

    public function setActiveTab(int $hTab, int $index): void
    {
        if ($hTab === 0) {
            return;
        }
        if ($this->matrix->isOnline('avis_tab.dll')) {
            $rc = $this->matrix->call('avis_tab.dll', 'AvisTab_SetSelected', $hTab, $index);
            if ($rc !== false) {
                return;
            }
        }
        // TCM_SETCURSEL = 0x130C
        $this->matrix->win32('SendMessageA', $hTab, 0x130C, $index, 0);
    }

    /* =====================================================================
     * RichEdit / Scintilla Code & Console Surface (avis_rich.dll)
     * ===================================================================== */

    public function createRichEditor(int $hParent, int $ctrlId, string $initialText, int $x, int $y, int $w, int $h, bool $readOnly = false): int
    {
        if ($this->matrix->isOnline('avis_rich.dll')) {
            $hRich = (int) $this->matrix->invoke('avis_rich.dll', 'AvisRich_CreateA', $hParent, $ctrlId, $x, $y, $w, $h, $readOnly ? 1 : 0);
            if ($hRich !== 0) {
                $this->setRichText($hRich, $initialText);
                return $hRich;
            }
        }
        $style = 0x002000C4 | 0x00100000 | ($readOnly ? 0x0800 : 0);
        return $this->createControl($hParent, 'EDIT', $ctrlId, $initialText, $x, $y, $w, $h, $style);
    }

    public function setRichText(int $hRich, string $text): void
    {
        if ($hRich === 0) {
            return;
        }
        if ($this->matrix->isOnline('avis_rich.dll')) {
            $rc = $this->matrix->call('avis_rich.dll', 'AvisRich_SetTextA', $hRich, $text);
            if ($rc !== false) {
                return;
            }
        }
        $this->setText($hRich, $text);
    }

    public function getRichText(int $hRich, int $maxBytes = 65536): string
    {
        if ($hRich === 0) {
            return '';
        }
        if ($this->matrix->isOnline('avis_rich.dll')) {
            $buf = $this->matrix->alloc($maxBytes);
            if ($buf !== 0) {
                try {
                    $rc = $this->matrix->call('avis_rich.dll', 'AvisRich_GetTextA', $hRich, $buf, $maxBytes);
                    if ($rc !== false && (int) $rc > 0) {
                        return $this->matrix->readUtf8($buf, $maxBytes);
                    }
                } finally {
                    $this->matrix->freeMem($buf);
                }
            }
        }
        return $this->getText($hRich, $maxBytes);
    }

    public function appendRichText(int $hRich, string $text): void
    {
        if ($hRich === 0 || $text === '') {
            return;
        }
        if ($this->matrix->isOnline('avis_rich.dll')) {
            $rc = $this->matrix->call('avis_rich.dll', 'AvisRich_AppendTextA', $hRich, $text);
            if ($rc !== false) {
                return;
            }
        }
        $cur = $this->getRichText($hRich, 65536) . $text;
        if (strlen($cur) > 32000) {
            $cur = substr($cur, -24000);
        }
        $this->setRichText($hRich, $cur);
    }

    /* =====================================================================
     * Project File Tree (avis_tree.dll)
     * ===================================================================== */

    public function createFileTree(int $hParent, int $ctrlId, int $x, int $y, int $w, int $h): int
    {
        if ($this->matrix->isOnline('avis_tree.dll')) {
            $hTree = (int) $this->matrix->invoke('avis_tree.dll', 'AvisTree_CreateA', $hParent, $ctrlId, $x, $y, $w, $h);
            if ($hTree !== 0) {
                $this->trackGuid('IDE_FILE_TREE', $hTree);
                return $hTree;
            }
        }
        // Fallback: hierarchical listbox if avis_tree export name differs
$hFallback = $this->createControl($hParent, 'LISTBOX', $ctrlId, '', $x, $y, $w, $h, 0x00200001 | 0x00100000);
$this->trackGuid('IDE_FILE_TREE', $hFallback);
return $hFallback;
}
public function clearTree(int $hTree): void
{
if ($hTree === 0) {
return;
}
if ($this->matrix->isOnline('avis_tree.dll')) {
$rc = $this->matrix->call('avis_tree.dll', 'AvisTree_Clear', $hTree);
if ($rc !== false) {
return;
}
}
$this->clearItems($hTree);
}
public function addTreeRoot(int $hTree, string $label): int
{
if ($hTree === 0) {
return 0;
}
if ($this->matrix->isOnline('avis_tree.dll')) {
$node = $this->matrix->call('avis_tree.dll', 'AvisTree_AddRootA', $hTree, $label);
if ($node !== false && (int) $node !== 0) {
return (int) $node;
}
}
return $this->addItem($hTree, '[' . $label . ']');
}
public function addTreeChild(int $hTree, int $parentNode, string $label, string $tagPath = ''): int
{
if ($hTree === 0) {
return 0;
}
if ($this->matrix->isOnline('avis_tree.dll')) {
$node = $this->matrix->call('avis_tree.dll', 'AvisTree_AddChildA', $hTree, $parentNode, $label, $tagPath);
if ($node !== false && (int) $node !== 0) {
return (int) $node;
}
}
return $this->addItem($hTree, '  ' . $label);
}
public function getSelectedTreeTag(int $hTree): string
{
if ($hTree === 0) {
return '';
}
if ($this->matrix->isOnline('avis_tree.dll')) {
$buf = $this->matrix->alloc(1024);
if ($buf !== 0) {
try {
$rc = $this->matrix->call('avis_tree.dll', 'AvisTree_GetSelectedTagA', $hTree, $buf, 1024);
if ($rc !== false && (int) $rc > 0) {
return $this->matrix->readUtf8($buf, 1024);
}
} finally {
$this->matrix->freeMem($buf);
}
}
}
return '';
}
/* =====================================================================
* Tracker Bindings (avis_tracker.dll)
* ===================================================================== */
public function trackGuid(string $guid, int $handle): void
{
if ($this->matrix->isOnline('avis_tracker.dll') && $handle !== 0) {
$this->matrix->call('avis_tracker.dll', 'AvisTrack_BindGuidA', $guid, $handle);
}
}
}