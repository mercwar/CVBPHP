<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowTracker.php';

class CvbWindowBrowser
{
    public const LVS_ICON             = 0x0000;
    public const LVS_SINGLESEL        = 0x0004;
    public const LVS_AUTOARRANGE      = 0x0100;

    public const LVM_SETIMAGELIST     = 0x1003;
    public const LVM_DELETEALLITEMS   = 0x1009;
    public const LVM_INSERTITEMA      = 0x1007;
    public const LVM_GETNEXTITEM      = 0x100C;
    public const LVNI_SELECTED        = 0x0002;
    public const LVSIL_NORMAL         = 0;

    public const LVIF_TEXT            = 0x0001;
    public const LVIF_IMAGE           = 0x0002;

    public static int $hwndBrowser = 0;
    public static int $hwndListView = 0;
    public static int $hImageList = 0;

    /** @var array<int, string> */
    public static array $indexToWinKey = array();

    public static function openOrRefresh(object $ideForm): int
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return 0;
        }

        if (self::$hwndBrowser !== 0 && $bridge->callWin32('user32.dll', 'IsWindow', array(self::$hwndBrowser)) !== 0) {
            self::refreshIcons($bridge);
            CvbWindowTracker::activateWindow($bridge, $hwndClient, self::$hwndBrowser);
            return self::$hwndBrowser;
        }

        $hInst = $bridge->callWin32('kernel32.dll', 'GetModuleHandleA', array(0));
        self::$hwndBrowser = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
            CvbWin32Bridge::WS_EX_MDICHILD,
            'STATIC',
            'Window Browser (Win 3.1 MDI Program Group)',
            CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_OVERLAPPEDWINDOW | CvbWin32Bridge::WS_CLIPCHILDREN | CvbWin32Bridge::SS_NOTIFY,
            40,
            30,
            560,
            340,
            $hwndClient,
            13900,
            $hInst,
            0,
        ));

        if (self::$hwndBrowser === 0) {
            return 0;
        }

        $rectPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        [$cw, $ch] = $bridge->eventLoop->dragSizer->readClientSize(self::$hwndBrowser, $rectPtr);
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));

        $lvStyle = CvbWin32Bridge::WS_CHILD
            | CvbWin32Bridge::WS_VISIBLE
            | self::LVS_ICON
            | self::LVS_SINGLESEL
            | self::LVS_AUTOARRANGE;

        self::$hwndListView = $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
            0,
            'SysListView32',
            '',
            $lvStyle,
            0,
            0,
            max(200, $cw),
            max(140, $ch),
            self::$hwndBrowser,
            13901,
            $hInst,
            0,
        ));

        self::initWin31ImageList($bridge);
        self::refreshIcons($bridge);

        $bridge->callWin32('user32.dll', 'ShowWindow', array(self::$hwndBrowser, 1));
        $bridge->callWin32('user32.dll', 'UpdateWindow', array(self::$hwndBrowser));

        $winObj = new class($ideForm->DLL, 'WindowBrowser', $bridge, self::$hwndBrowser) {
            public object $DLL;
            public string $name;
            public CvbWin32Bridge $bridge;
            public int $hwnd;
            public array $properties = array('BackColor' => 1973790);

            public function __construct(object $DLL, string $name, CvbWin32Bridge $bridge, int $hwnd)
            {
                $this->DLL    = $DLL;
                $this->name   = $name;
                $this->bridge = $bridge;
                $this->hwnd   = $hwnd;
            }

            public function saveCookie(): void
            {
                CvbWindowBrowser::$hwndBrowser  = 0;
                CvbWindowBrowser::$hwndListView = 0;
            }
        };

        $ideForm->runtimeChildWindows[self::$hwndBrowser] = $winObj;
        CvbWindowTracker::activateWindow($bridge, $hwndClient, self::$hwndBrowser);
        return self::$hwndBrowser;
    }

    public static function refreshIcons(CvbWin32Bridge $bridge): void
    {
        if (self::$hwndListView === 0 || $bridge->callWin32('user32.dll', 'IsWindow', array(self::$hwndListView)) === 0) {
            return;
        }

        $bridge->callWin32('user32.dll', 'SendMessageA', array(self::$hwndListView, self::LVM_DELETEALLITEMS, 0, 0));
        self::$indexToWinKey = array();

        $live = CvbWindowTracker::getLiveWindows($bridge);
        // x64 LVITEMA = 88 bytes: mask(0), iItem(4), iSubItem(8), state(12), stateMask(16), pszText(24), cchTextMax(32), iImage(36)
        $lviPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(88));
        $idx    = 0;

        foreach ($live as $key => $meta) {
            $iconIdx = match ((string) ($meta['iconType'] ?? 'code')) {
                'designer' => 0,
                'form'     => 1,
                'resource' => 2,
                default    => 3,
            };

            $label   = (string) $meta['title'] . "\r\n[" . strtoupper((string) $meta['kind']) . ']';
            $textPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array($label));

            $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($lviPtr, 88));
            $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($lviPtr, 0, self::LVIF_TEXT | self::LVIF_IMAGE));
            $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($lviPtr, 4, $idx));
            $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($lviPtr, 24, $textPtr));
            $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($lviPtr, 36, $iconIdx));

            $bridge->callWin32('user32.dll', 'SendMessageA', array(self::$hwndListView, self::LVM_INSERTITEMA, 0, $lviPtr));
            $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($textPtr));

            self::$indexToWinKey[$idx] = $key;
            $idx++;
        }

        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($lviPtr));
    }

    public static function activateSelectedIcon(CvbWin32Bridge $bridge, int $hwndClient): bool
    {
        if (self::$hwndListView === 0) {
            return false;
        }
        $sel = $bridge->callWin32('user32.dll', 'SendMessageA', array(self::$hwndListView, self::LVM_GETNEXTITEM, -1, self::LVNI_SELECTED));
        if ($sel >= 0 && isset(self::$indexToWinKey[$sel])) {
            $meta = CvbWindowTracker::findByKey($bridge, self::$indexToWinKey[$sel]);
            if ($meta !== null) {
                CvbWindowTracker::activateWindow($bridge, $hwndClient, (int) $meta['hwnd']);
                return true;
            }
        }
        return false;
    }

    private static function initWin31ImageList(CvbWin32Bridge $bridge): void
    {
        if (self::$hImageList !== 0) {
            $bridge->callWin32('user32.dll', 'SendMessageA', array(self::$hwndListView, self::LVM_SETIMAGELIST, self::LVSIL_NORMAL, self::$hImageList));
            return;
        }

        // ILC_COLOR32 (0x20) | ILC_MASK (0x01) = 0x21
        self::$hImageList = $bridge->callWin32('comctl32.dll', 'ImageList_Create', array(32, 32, 0x21, 4, 4));
        if (self::$hImageList === 0) {
            return;
        }

        // Distinct Win32 system icons for: 0=Designer (32515), 1=Form (32512), 2=Resource (32516), 3=Code (32513)
        foreach (array(32515, 32512, 32516, 32513) as $idi) {
            $hIcon = $bridge->callWin32('user32.dll', 'LoadIconA', array(0, $idi));
            if ($hIcon !== 0) {
                $bridge->callWin32('comctl32.dll', 'ImageList_ReplaceIcon', array(self::$hImageList, -1, $hIcon));
            }
        }

        $bridge->callWin32('user32.dll', 'SendMessageA', array(self::$hwndListView, self::LVM_SETIMAGELIST, self::LVSIL_NORMAL, self::$hImageList));
    }
}