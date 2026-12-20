<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbImage.php';

class CvbTrayIcon
{
    public const WM_TRAYICON      = 0x8042;
    public const WM_SETICON       = 0x0080;
    public const WM_COMMAND       = 0x0111;
    public const WM_LBUTTONUP     = 0x0202;
    public const WM_LBUTTONDBLCLK = 0x0203;
    public const WM_RBUTTONUP     = 0x0205;

    public const NIM_ADD          = 0x00000000;
    public const NIM_DELETE       = 0x00000002;

    public const NIF_MESSAGE      = 0x00000001;
    public const NIF_ICON         = 0x00000002;
    public const NIF_TIP          = 0x00000004;

    public const IDI_APPLICATION  = 32512;

    public const TRAY_CMD_RESTORE = 6001;
    public const TRAY_CMD_EXIT    = 6004;

    private CvbWin32Bridge $bridge;
    private int $hwndOwner = 0;
    private int $hIcon = 0;
    private int $trayId = 101;
    private bool $installed = false;
    private bool $wasRightDown = false;
    private bool $wasLeftDown = false;

    public function __construct(CvbWin32Bridge $bridge)
    {
        $this->bridge = $bridge;
    }

    public function install(
        int $hwndOwner,
        string $tooltip = 'CVBPHP v1.4 - MDI Workspace',
        string $sourcePng = '',
        bool $stripDarkBg = false
    ): bool {
        if ($hwndOwner === 0 || $this->installed) {
            return false;
        }

        $this->hwndOwner = $hwndOwner;
        $cvbphpDir       = dirname(__DIR__);
        $assetsDir       = $cvbphpDir . DIRECTORY_SEPARATOR . 'assets';
        $stagedPng       = $assetsDir . DIRECTORY_SEPARATOR . 'cvbpng.png';
        $stagedIco       = $assetsDir . DIRECTORY_SEPARATOR . 'cvbphp.ico';

        $this->hIcon = CvbImage::createHIconFromPng($this->bridge, $sourcePng, $stagedPng, $stagedIco);
        if ($this->hIcon === 0) {
            $this->hIcon = $this->bridge->callWin32('user32.dll', 'LoadIconA', [0, self::IDI_APPLICATION]);
        }

        if ($this->hIcon !== 0) {
            $this->bridge->callWin32('user32.dll', 'SendMessageA', [$hwndOwner, self::WM_SETICON, 0, $this->hIcon]);
            $this->bridge->callWin32('user32.dll', 'SendMessageA', [$hwndOwner, self::WM_SETICON, 1, $this->hIcon]);
        }

        $nidPtr = $this->allocNotifyIconData($hwndOwner, $tooltip);
        $ok     = $this->bridge->callWin32('shell32.dll', 'Shell_NotifyIconA', [self::NIM_ADD, $nidPtr]);
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$nidPtr]);

        $this->installed = ($ok !== 0);
        return $this->installed;
    }

    public function remove(): void
    {
        if (!$this->installed || $this->hwndOwner === 0) {
            return;
        }

        $nidPtr = $this->allocNotifyIconData($this->hwndOwner, '');
        $this->bridge->callWin32('shell32.dll', 'Shell_NotifyIconA', [self::NIM_DELETE, $nidPtr]);
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$nidPtr]);
        $this->installed = false;
    }

    public function pollTrayClick(object $form, int $ptPtr, int $rectPtr): bool
    {
        if (!$this->installed || $this->hwndOwner === 0) {
            return true;
        }

        $rDown = (($this->bridge->callWin32('user32.dll', 'GetAsyncKeyState', [0x02]) & 0x8000) !== 0);
        $lDown = (($this->bridge->callWin32('user32.dll', 'GetAsyncKeyState', [0x01]) & 0x8000) !== 0);

        $rReleased = ($this->wasRightDown && !$rDown);
        $lReleased = ($this->wasLeftDown && !$lDown);

        $this->wasRightDown = $rDown;
        $this->wasLeftDown  = $lDown;

        if (!$rReleased && !$lReleased) {
            return true;
        }

        if (!$this->isCursorOverTrayIcon($ptPtr, $rectPtr)) {
            return true;
        }

        if ($lReleased) {
            $this->restoreWorkspaceWindow();
            return true;
        }

        return $this->showTrayContextMenu($form, $ptPtr, $rectPtr);
    }

    public function handleTrayEvent(object $form, int $lParam, int $ptPtr, int $rectPtr): bool
    {
        $mouseMsg = $lParam & 0xFFFF;
        if ($mouseMsg === self::WM_LBUTTONUP || $mouseMsg === self::WM_LBUTTONDBLCLK) {
            $this->restoreWorkspaceWindow();
            return true;
        }
        if ($mouseMsg === self::WM_RBUTTONUP) {
            return $this->showTrayContextMenu($form, $ptPtr, $rectPtr);
        }
        return true;
    }

    private function isCursorOverTrayIcon(int $ptPtr, int $rectPtr): bool
    {
        $idPtr = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [40]);
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$idPtr, 40]);
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$idPtr, 0, 40]);
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', [$idPtr, 8, $this->hwndOwner]);
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$idPtr, 16, $this->trayId]);

        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$rectPtr, 16]);
        $hr = $this->bridge->callWin32('shell32.dll', 'Shell_NotifyIconGetRect', [$idPtr, $rectPtr]);
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$idPtr]);

        if ($hr !== 0) {
            return false;
        }

        $dragSizer = $this->bridge->eventLoop->dragSizer;
        $left      = $dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 0]));
        $top       = $dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 4]));
        $right     = $dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 8]));
        $bottom    = $dragSizer->toSigned32((int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', [$rectPtr, 12]));

        [$cx, $cy] = $dragSizer->readCursorPos($ptPtr);

        return ($cx >= $left && $cx <= $right && $cy >= $top && $cy <= $bottom);
    }

    /**
     * Loads the tray context menu 100% from [TrayMenu] and [Menu.*] in MDIForm.ini.
     */
    private function showTrayContextMenu(object $form, int $ptPtr, int $rectPtr): bool
    {
        [$curX, $curY] = $this->bridge->eventLoop->dragSizer->readCursorPos($ptPtr);

        $this->bridge->callWin32('user32.dll', 'SetForegroundWindow', [$this->hwndOwner]);

        $iniPath     = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'IDE' . DIRECTORY_SEPARATOR . 'MDIForm.ini';
        $iniSections = CvbWin32Bridge::parseMenuIniFile($iniPath);
        if (empty($iniSections)) {
            $iniSections = is_array($form->masterIni ?? null) ? $form->masterIni : [];
        }



        $traySec = is_array($iniSections['TrayMenu'] ?? null) ? $iniSections['TrayMenu'] : [];
        $hPopup  = (int) $this->bridge->callRedist('avis_menu.dll', 'AvisMenu_CreatePopup', []);

        foreach ($traySec as $key => $spec) {
            $keyStr = (string) $key;
            $raw    = trim((string) $spec);

            if (str_starts_with($keyStr, 'Sub')) {
                $parts = array_pad(array_map('trim', explode(';', trim($raw, " \t\r\n\"'"))), 2, '');
                [$secKey, $subCaption] = $parts;
                if ($secKey === '') {
                    continue;
                }
                if ($subCaption === '') {
                    $subCaption = $secKey;
                }

                $itemsSec = is_array($iniSections['Menu.' . $secKey] ?? null) ? $iniSections['Menu.' . $secKey] : [];
                if (empty($itemsSec)) {
                    continue;
                }

                $hSub = (int) $this->bridge->callRedist('avis_menu.dll', 'AvisMenu_CreatePopup', []);
                $this->appendIniItemsToPopup($hSub, $itemsSec);
                $this->bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendSubMenuA', [$hPopup, $hSub, $subCaption]);
                continue;
            }


            if (str_starts_with($keyStr, 'Item')) {
                $this->appendSingleIniItem($hPopup, $raw);
            }
        }

        $picked = (int) $this->bridge->callRedist('avis_menu.dll', 'AvisMenu_ShowContextMenu', [
            $hPopup,
            $this->hwndOwner,
            $curX,
            $curY,
        ]);
        $this->bridge->callRedist('avis_menu.dll', 'AvisMenu_Destroy', [$hPopup]);

        if ($picked === self::TRAY_CMD_RESTORE) {
            $this->restoreWorkspaceWindow();
        } elseif ($picked === self::TRAY_CMD_EXIT || $picked === 1006) {
            CvbCookieStore::saveLiveFormToFile($form, $this->bridge, $rectPtr, $ptPtr);
            $this->remove();
            return !$this->bridge->eventLoop->hitRouter->requestFormClose($form, $this->hwndOwner, 0);
        } elseif ($picked > 0) {
            $this->restoreWorkspaceWindow();
            $this->bridge->callWin32('user32.dll', 'PostMessageA', [$this->hwndOwner, self::WM_COMMAND, $picked, 0]);
        }

        return true;
    }

    /**
     * @param array<string, mixed> $itemsSec
     */
    private function appendIniItemsToPopup(int $hTargetPopup, array $itemsSec): void
    {
        foreach ($itemsSec as $itemKey => $itemSpec) {
            if (!str_starts_with((string) $itemKey, 'Item')) {
                continue;
            }
            $this->appendSingleIniItem($hTargetPopup, trim((string) $itemSpec));
        }
    }

    private function appendSingleIniItem(int $hTargetPopup, string $raw): void
    {
        $raw = trim($raw, " \t\r\n\"'");
        if ($raw === '-' || $raw === '---') {
            $this->bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendSeparator', [$hTargetPopup]);
            return;
        }

        $cols = array_pad(array_map('trim', explode(';', $raw)), 4, '');
        [$cmdStr, $caption, $shortcut, $flagsStr] = $cols;
        $cmdId = (int) $cmdStr;
        $flags = (int) $flagsStr;

        if ($cmdId <= 0 || $caption === '') {
            return;
        }

        $label = ($shortcut !== '') ? ($caption . "\t" . $shortcut) : $caption;
        $this->bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', [$hTargetPopup, $cmdId, $label, $flags]);
    }


public function restoreWorkspaceWindow(): void
{
if ($this->hwndOwner === 0) {
return;
}
if ($this->bridge->callWin32('user32.dll', 'IsIconic', [$this->hwndOwner]) !== 0) {
$this->bridge->callWin32('user32.dll', 'ShowWindow', [$this->hwndOwner, 9]);
} else {
$this->bridge->callWin32('user32.dll', 'ShowWindow', [$this->hwndOwner, 5]);
}
$this->bridge->callWin32('user32.dll', 'SetForegroundWindow', [$this->hwndOwner]);
}
private function allocNotifyIconData(int $targetHwnd, string $tooltip): int
{
$cbSize = 952;
$ptr    = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [$cbSize]);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', [$ptr, $cbSize]);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ptr, 0, $cbSize]);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', [$ptr, 8, $targetHwnd]);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ptr, 16, $this->trayId]);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ptr, 20, self::NIF_MESSAGE | self::NIF_ICON | self::NIF_TIP]);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ptr, 24, self::WM_TRAYICON]);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', [$ptr, 32, $this->hIcon]);
$tipBytes = substr($tooltip, 0, 127) . "\0";
$len      = strlen($tipBytes);
for ($i = 0; $i < $len; $i += 4) {
$b0   = ord($tipBytes[$i]);
$b1   = ($i + 1 < $len) ? ord($tipBytes[$i + 1]) : 0;
$b2   = ($i + 2 < $len) ? ord($tipBytes[$i + 2]) : 0;
$b3   = ($i + 3 < $len) ? ord($tipBytes[$i + 3]) : 0;
$word = $b0 | ($b1 << 8) | ($b2 << 16) | ($b3 << 24);
$this->bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', [$ptr, 40 + $i, $word]);
}
return $ptr;
}
}