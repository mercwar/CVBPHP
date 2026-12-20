<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32Native.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32EventLoop.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTabDockSidebar.php';

class CvbWin32Bridge extends CvbWin32Native
{
    public const WS_OVERLAPPEDWINDOW = 0x00CF0000;
    public const WS_VISIBLE          = 0x10000000;
    public const WS_CHILD            = 0x40000000;
    public const WS_CLIPCHILDREN     = 0x02000000;
    public const WS_CLIPSIBLINGS     = 0x04000000;
    public const WS_VSCROLL          = 0x00200000;
    public const WS_HSCROLL          = 0x00100000;
    public const WS_TABSTOP          = 0x00010000;
    public const WS_BORDER           = 0x00800000;
    public const SS_NOTIFY           = 0x00000100;
    public const ES_MULTILINE        = 0x00000004;
    public const ES_AUTOVSCROLL      = 0x00000040;
    public const ES_AUTOHSCROLL      = 0x00000080;
    public const ES_WANTRETURN       = 0x00001000;
    public const WS_EX_CLIENTEDGE    = 0x00000200;
    public const WS_EX_MDICHILD      = 0x00000040;

    public CvbWin32EventLoop $eventLoop;

    public function __construct(string $v14Root)
    {
        parent::__construct($v14Root);
        $this->eventLoop = new CvbWin32EventLoop($this);
    }

    /**
     * Parses an INI file line-by-line without stripping semicolons inside values.
     *
     * @return array<string, array<string, string>>
     */
    public static function parseMenuIniFile(string $iniPath): array
    {
        if (!is_file($iniPath)) {
            return [];
        }

        $sections = [];
        $current  = '';
        $lines    = file($iniPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === ';' || $trimmed[0] === '#') {
                continue;
            }
            if ($trimmed[0] === '[' && str_ends_with($trimmed, ']')) {
                $current            = trim(substr($trimmed, 1, -1));
                $sections[$current] = $sections[$current] ?? [];
                continue;
            }
            if ($current !== '' && str_contains($trimmed, '=')) {
                [$k, $v] = explode('=', $trimmed, 2);
                $sections[$current][trim($k)] = trim($v, " \t\r\n\"'");
            }
        }

        return $sections;
    }

    /**
     * @param array<string, mixed> $geom
     * @param array<string, mixed> $frameGeom
     */
    public function spawnFormWindow(
        object $form,
        array $geom,
        int $winProcId,
        string $menuDll,
        array $frameGeom = ['left' => 100, 'top' => 80, 'width' => 1120, 'height' => 720, 'window_state' => 0]
    ): void {
        $hInst      = $this->callWin32('kernel32.dll', 'GetModuleHandleA', [0]);
        $ideTitle   = 'CVBPHP v1.4 - MDI Workspace';
        $childTitle = (string) ($form->properties['Caption'] ?? $form->name);

        $fLeft  = (int) ($frameGeom['left'] ?? 100);
        $fTop   = (int) ($frameGeom['top'] ?? 80);
        $fW     = (int) ($frameGeom['width'] ?? 1120);
        $fH     = (int) ($frameGeom['height'] ?? 720);
        $fState = (int) ($frameGeom['window_state'] ?? 0);

        $cLeft  = (int) ($geom['left'] ?? 40);
        $cTop   = (int) ($geom['top'] ?? 40);
        $cW     = (int) ($geom['outer_width'] ?? 436);
        $cH     = (int) ($geom['outer_height'] ?? 279);
        $cState = (int) ($geom['window_state'] ?? 0);

        $hwndMdiFrame = $this->callWin32('user32.dll', 'CreateWindowExA', [
            0,
            'STATIC',
            $ideTitle,
            self::WS_OVERLAPPEDWINDOW | self::WS_CLIPCHILDREN | self::SS_NOTIFY,
            $fLeft,
            $fTop,
            $fW,
            $fH,
            0,
            0,
            $hInst,
            0,
        ]);
        $form->hwndMdiFrame = $hwndMdiFrame;

        // Build top-level menu bar directly from MDIForm.ini (preserving semicolons)
        $this->callRedist($menuDll, 'AvisMenu_Init', []);
        $form->hMenuBar = (int) $this->callRedist($menuDll, 'AvisMenu_CreateBar', []);
        $hWinPopup      = 0;

        $iniPath     = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'IDE' . DIRECTORY_SEPARATOR . 'MDIForm.ini';
        $iniSections = self::parseMenuIniFile($iniPath);
        if (!empty($iniSections)) {
            $form->masterIni = $iniSections;
        } elseif (is_array($form->masterIni ?? null)) {
            $iniSections = $form->masterIni;
        }

        $menuBarSec = is_array($iniSections['MenuBar'] ?? null) ? $iniSections['MenuBar'] : [];
        $winIdx     = (int) ($menuBarSec['WindowMenuIndex'] ?? 8);
        $topIndex   = 0;

        foreach ($menuBarSec as $key => $spec) {
            if (!str_starts_with((string) $key, 'Top')) {
                continue;
            }

            $parts = array_pad(array_map('trim', explode(';', trim((string) $spec, " \t\r\n\"'"))), 2, '');
            [$secKey, $topCaption] = $parts;
            if ($secKey === '') {
                continue;
            }
            if ($topCaption === '') {
                $topCaption = $secKey;
            }

            $hPopup   = (int) $this->callRedist($menuDll, 'AvisMenu_CreatePopup', []);
            $itemsSec = is_array($iniSections['Menu.' . $secKey] ?? null) ? $iniSections['Menu.' . $secKey] : [];

            foreach ($itemsSec as $itemKey => $itemSpec) {
                if (!str_starts_with((string) $itemKey, 'Item')) {
                    continue;
                }

                $raw = trim((string) $itemSpec, " \t\r\n\"'");
                if ($raw === '-' || $raw === '---') {
                    $this->callRedist($menuDll, 'AvisMenu_AppendSeparator', [$hPopup]);
                    continue;
                }

                $cols = array_pad(array_map('trim', explode(';', $raw)), 4, '');
                [$cmdStr, $caption, $shortcut, $flagsStr] = $cols;
                $cmdId = (int) $cmdStr;
                $flags = (int) $flagsStr;

                if ($cmdId <= 0 || $caption === '') {
                    continue;
                }

                $label = ($shortcut !== '') ? ($caption . "\t" . $shortcut) : $caption;
                $this->callRedist($menuDll, 'AvisMenu_AppendItemA', [$hPopup, $cmdId, $label, $flags]);
            }

            $this->callRedist($menuDll, 'AvisMenu_AppendSubMenuA', [$form->hMenuBar, $hPopup, $topCaption]);

            if ($topIndex === $winIdx || stripos(str_replace('&', '', $topCaption), 'Window') === 0) {
                $hWinPopup = $hPopup;
            }
            $topIndex++;
        }

        if ($hwndMdiFrame !== 0 && $form->hMenuBar !== 0) {
            $this->callRedist($menuDll, 'AvisMenu_AttachToWindow', [$hwndMdiFrame, $form->hMenuBar]);
            $this->callWin32('user32.dll', 'DrawMenuBar', [$hwndMdiFrame]);

        }

        $ccsPtr = (int) $this->callRedist('avis_dll.dll', 'AvisDll_Alloc', [16]);
        $this->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$ccsPtr, 16]);
        $this->callRedist('avis_dll.dll', 'AvisDll_WriteI64', [$ccsPtr, 0, $hWinPopup]);
        $this->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ccsPtr, 8, 50000]);

        $hwndMdiClient = $this->callWin32('user32.dll', 'CreateWindowExA', [
            self::WS_EX_CLIENTEDGE,
            'MDICLIENT',
            '',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_CLIPCHILDREN | self::WS_CLIPSIBLINGS | self::WS_VSCROLL | self::WS_HSCROLL,
            0,
            0,
            max(400, $fW - 16),
            max(260, $fH - 60),
            $hwndMdiFrame,
            0xCAC,
            $hInst,
            $ccsPtr,
        ]);
        $form->hwndMdiClient = $hwndMdiClient;
        $this->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$ccsPtr]);

        $form->hwnd = $this->callWin32('user32.dll', 'CreateWindowExA', [
            self::WS_EX_MDICHILD,
            'STATIC',
            $childTitle,
            self::WS_CHILD | self::WS_OVERLAPPEDWINDOW | self::WS_CLIPCHILDREN | self::SS_NOTIFY,
            $cLeft,
            $cTop,
            $cW,
            $cH,
            $hwndMdiClient,
            $winProcId,
            $hInst,
            0,
        ]);

        foreach ($form->controls as $cName => $cData) {
            $r      = $cData['rect'];
            $wClass = (string) $cData['win_class'];
            $text   = (string) ($cData['Text'] !== '' ? $cData['Text'] : $cData['Caption']);
            $style  = self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP;

            if ($wClass === 'EDIT') {
                $style |= self::WS_BORDER | self::ES_AUTOHSCROLL;
                if ((int) ($r['h'] ?? 28) > 40) {
                    $style |= self::ES_MULTILINE | self::ES_AUTOVSCROLL | self::WS_VSCROLL | self::ES_WANTRETURN;
                }
            } elseif ($wClass === 'STATIC') {
                $style |= self::SS_NOTIFY;
            }

            $form->childHwnds[$cName] = $this->callWin32('user32.dll', 'CreateWindowExA', [
                0,
                $wClass,
                $text,
                $style,
                (int) $r['x'],
                (int) $r['y'],
                (int) $r['w'],
                (int) $r['h'],
                $form->hwnd,
                (int) $cData['proc_id'],
                $hInst,
                0,
            ]);
        }

        if ($hwndMdiFrame !== 0) {
            $this->callWin32('user32.dll', 'ShowWindow', [$hwndMdiFrame, 1]);
            if ($fState !== 0) {
                $this->setFrameWindowState($hwndMdiFrame, $fState);
            }
            $this->callWin32('user32.dll', 'UpdateWindow', [$hwndMdiFrame]);
        }

        if ($hwndMdiFrame !== 0 && $hwndMdiClient !== 0) {
            $rectPtr   = (int) $this->callRedist('avis_dll.dll', 'AvisDll_Alloc', [16]);
            [$cw, $ch] = $this->eventLoop->dragSizer->readClientSize($hwndMdiFrame, $rectPtr);

            $form->tabSidebar = new CvbTabDockSidebar($this);
            $form->tabSidebar->mount($hwndMdiFrame, $cw, $ch);
            $sbOffset = ($form->tabSidebar->activeMask !== 0) ? $form->tabSidebar->sidebarWidth : 0;

            $this->callWin32('user32.dll', 'MoveWindow', [$hwndMdiClient, $sbOffset, 0, max(200, $cw - $sbOffset), $ch, 1]);
            $this->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$rectPtr]);
        }

if ($form->hwnd !== 0) {
$this->callWin32('user32.dll', 'ShowWindow', [$form->hwnd, 1]);
if ($cState !== 0) {
$this->setMdiChildState($hwndMdiClient, $form->hwnd, $cState);
}
$this->callWin32('user32.dll', 'UpdateWindow', [$form->hwnd]);
}
$form->properties['WindowState'] = $cState;
}
public function syncControlTextFromWin32(object $form, string $ctrlName): string
{
$hwndCtrl = (int) ($form->childHwnds[$ctrlName] ?? 0);
if ($hwndCtrl === 0) {
return (string) ($form->controls[$ctrlName]['Text'] ?? '');
}
$len = $this->callWin32('user32.dll', 'GetWindowTextLengthA', [$hwndCtrl]);
if ($len <= 0) {
$form->controls[$ctrlName]['Text']    = '';
$form->controls[$ctrlName]['Caption'] = '';
return '';
}
$bufSize = $len + 2;
$bufPtr  = (int) $this->callRedist('avis_dll.dll', 'AvisDll_Alloc', [$bufSize]);
$this->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$bufPtr, $bufSize]);
$this->callWin32('user32.dll', 'GetWindowTextA', [$hwndCtrl, $bufPtr, $bufSize]);
$chars = '';
for ($i = 0; $i < $len; $i += 4) {
$word = (int) $this->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$bufPtr, $i]);
for ($b = 0; $b < 4 && ($i + $b) < $len; $b++) {
$byte = ($word >> ($b * 8)) & 0xFF;
if ($byte === 0) {
break 2;
}
$chars .= chr($byte);
}
}
$this->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$bufPtr]);
$form->controls[$ctrlName]['Text']    = $chars;
$form->controls[$ctrlName]['Caption'] = $chars;
return $chars;
}
public function pushControlTextToWin32(object $form, string $ctrlName, string $newText): void
{
$form->controls[$ctrlName]['Text']    = $newText;
$form->controls[$ctrlName]['Caption'] = $newText;
$hwndCtrl = (int) ($form->childHwnds[$ctrlName] ?? 0);
if ($hwndCtrl !== 0) {
$this->callWin32('user32.dll', 'SetWindowTextA', [$hwndCtrl, $newText]);
}
}
public function runMessageLoop(object $form): void
{
$this->eventLoop->run($form);
}
}