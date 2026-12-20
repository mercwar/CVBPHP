<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Reusable Pure Win32 SysTreeView32 Wrapper (Zero DLL Hook Overrides)
 * Location: programs\ide\CvbWin32TreeView.php
 */
final class CvbWin32TreeView
{
    private const TVS_HASBUTTONS    = 0x0001;
    private const TVS_HASLINES      = 0x0002;
    private const TVS_LINESATROOT   = 0x0004;
    private const TVS_SHOWSELALWAYS = 0x0020;

    private const TVM_INSERTITEMA   = 0x1100;
    private const TVM_DELETEITEM    = 0x1101;
    private const TVM_EXPAND        = 0x1102;
    private const TVM_GETNEXTITEM   = 0x110A;
    private const TVM_SELECTITEM    = 0x110B;
    private const TVM_HITTEST       = 0x1111;
    private const TVM_SETBKCOLOR    = 0x111D;
    private const TVM_SETTEXTCOLOR  = 0x111E;

    private const TVGN_CARET        = 0x0009;
    private const TVE_EXPAND        = 0x0002;

    public int $hwnd = 0;

    /** @var array<int, string> */
    private array $itemTags = array();

    public function create(int $hwndParent, int $controlId, int $x, int $y, int $w, int $h): int
    {
        $style = self::TVS_HASBUTTONS
            | self::TVS_HASLINES
            | self::TVS_LINESATROOT
            | self::TVS_SHOWSELALWAYS
            | 0x00800000  // WS_BORDER
            | 0x04000000; // WS_CLIPSIBLINGS

        $this->hwnd = AvisWinCtrl::createControl(
            $hwndParent,
            'SysTreeView32',
            $controlId,
            '',
            $x,
            $y,
            $w,
            $h,
            $style
        );

        if ($this->hwnd !== 0) {
            AvisWin32::SendMessageA($this->hwnd, self::TVM_SETBKCOLOR, 0, 0x00221B16);
            AvisWin32::SendMessageA($this->hwnd, self::TVM_SETTEXTCOLOR, 0, 0x00F3EDE6);
        }

        return $this->hwnd;
    }

    public function setBounds(int $x, int $y, int $w, int $h): void
    {
        if ($this->hwnd !== 0) {
            AvisWinCtrl::setBounds($this->hwnd, $x, $y, $w, $h);
        }
    }

    public function show(int $cmdShow): void
    {
        if ($this->hwnd !== 0) {
            AvisWinCtrl::show($this->hwnd, $cmdShow);
        }
    }

    public function clear(): void
    {
        if ($this->hwnd === 0) {
            return;
        }
        $this->itemTags = array();
        AvisWin32::SendMessageA($this->hwnd, self::TVM_DELETEITEM, 0, -65536);
    }

    public function insertNode(int $hParent, string $text, string $tag = ''): int
    {
        if ($this->hwnd === 0) {
            return 0;
        }

        $strLen = strlen($text);
        $pText  = AvisCore::alloc($strLen + 2);
        if ($pText === 0) {
            return 0;
        }

        $parentVal = ($hParent === 0) ? -65536 : $hParent;
        $lastVal   = -65534;

        $struct = pack(
            'qqLLqLLqllllq',
            $parentVal,
            $lastVal,
            0x0001,
            0,
            0,
            0,
            0,
            $pText,
            $strLen,
            0,
            0,
            0,
            0
        );

        $pStruct = AvisCore::alloc(strlen($struct) + 8);
        if ($pStruct === 0) {
            AvisCore::free($pText);
            return 0;
        }

        try {
            AvisCore::call('kernel32.dll', 'lstrcpyA', $pText, $text);
            AvisCore::call('kernel32.dll', 'RtlMoveMemory', $pStruct, $struct, strlen($struct));
            $hItem = (int) AvisWin32::SendMessageA($this->hwnd, self::TVM_INSERTITEMA, 0, $pStruct);
            if ($hItem !== 0 && $tag !== '') {
                $this->itemTags[$hItem] = $tag;
            }
            return $hItem;
        } finally {
            AvisCore::free($pStruct);
            AvisCore::free($pText);
        }
    }

    public function expand(int $hNode): void
    {
        if ($this->hwnd !== 0 && $hNode !== 0) {
            AvisWin32::SendMessageA($this->hwnd, self::TVM_EXPAND, self::TVE_EXPAND, $hNode);
        }
    }

    public function getSelectedTag(): string
    {
        if ($this->hwnd === 0) {
            return '';
        }
        $hSel = (int) AvisWin32::SendMessageA($this->hwnd, self::TVM_GETNEXTITEM, self::TVGN_CARET, 0);
        return $this->itemTags[$hSel] ?? '';
    }

    public function selectItemAtCursor(): void
    {
        if ($this->hwnd === 0) {
            return;
        }

        $pPt = AvisCore::alloc(8);
        $pHt = AvisCore::alloc(24);
        if ($pPt === 0 || $pHt === 0) {
            if ($pPt !== 0) AvisCore::free($pPt);
            if ($pHt !== 0) AvisCore::free($pHt);
            return;
        }

        try {
            AvisWin32::GetCursorPos($pPt);
            AvisWin32::ScreenToClient($this->hwnd, $pPt);
            $raw = AvisCore::readUtf8($pPt, 8);
            if (strlen($raw) >= 8) {
                $htBuf = $raw . pack('LLq', 0, 0, 0);
                AvisCore::call('kernel32.dll', 'RtlMoveMemory', $pHt, $htBuf, 24);
                $hHit = (int) AvisWin32::SendMessageA($this->hwnd, self::TVM_HITTEST, 0, $pHt);
                if ($hHit !== 0) {
                    AvisWin32::SendMessageA($this->hwnd, self::TVM_SELECTITEM, self::TVGN_CARET, $hHit);
                }
            }
        } finally {
            AvisCore::free($pHt);
            AvisCore::free($pPt);
        }
    }
}
