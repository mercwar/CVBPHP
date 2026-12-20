<?php
declare(strict_types=1);

class AvisMdiChildLauncher
{
    public const GWL_STYLE        = -16;
    public const GWL_EXSTYLE      = -20;
    public const WS_CHILD         = 0x40000000;
    public const WS_POPUP         = 0x80000000;
    public const WS_VISIBLE       = 0x10000000;
    public const WS_CLIPSIBLINGS  = 0x04000000;
    public const WS_EX_MDICHILD   = 0x00000040;
    public const WM_MDICREATE     = 0x0220;
    public const WM_MDIACTIVATE   = 0x0222;
    public const WM_MDITILE       = 0x0226;

    /**
     * Finds the active CVBPHP MDI Frame & MDICLIENT handles if the IDE is open.
     *
     * @return array{hwndFrame: int, hwndClient: int}
     */
    public static function findIdeMdiHandles(object $bridge): array
    {
        $hwndFrame  = 0;
        $hwndClient = 0;
        $scan       = 0;

        while (true) {
            $scan = (int) $bridge->callWin32('user32.dll', 'FindWindowExA', array(0, $scan, 0, 0));
            if ($scan === 0) {
                break;
            }
            $hClient = (int) $bridge->callWin32('user32.dll', 'FindWindowExA', array($scan, 0, 'MDICLIENT', 0));
            if ($hClient !== 0) {
                $hwndFrame  = $scan;
                $hwndClient = $hClient;
                break;
            }
        }

        return array('hwndFrame' => $hwndFrame, 'hwndClient' => $hwndClient);
    }

    /**
     * Runs an .avis app file and reparents its loaded window into MDICLIENT as a true MDI child window.
     */
    public static function runAsMdiChild(object $ideForm, string $avisFilePath): int
    {
        if (!is_file($avisFilePath)) {
            return 0;
        }

        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            $found      = self::findIdeMdiHandles($bridge);
            $hwndClient = $found['hwndClient'];
        }

        // Snapshot existing top-level windows before running the .avis script
        $before = self::snapshotTopWindows($bridge);

        $DLL = $ideForm->DLL ?? new stdClass();
        if (!isset($DLL->vars) || !is_array($DLL->vars)) {
            $DLL->vars = array();
        }
        $DLL->vars['AVIS_MDI_CLIENT'] = $hwndClient;
        $DLL->vars['AVIS_MDI_MODE']   = 1;

        require $avisFilePath;

        // Detect newly created app window and convert it into an MDI child inside MDICLIENT
        $after     = self::snapshotTopWindows($bridge);
        $newHwnds  = array_diff($after, $before);
        $childHwnd = 0;

        foreach ($newHwnds as $hwnd) {
            if ($hwnd !== 0 && $hwnd !== $hwndClient) {
                self::attachHwndToMdiClient($bridge, $hwndClient, $hwnd);
                $childHwnd = $hwnd;
            }
        }

        if ($childHwnd !== 0 && class_exists('CvbWindowBrowser')) {
            CvbWindowBrowser::refreshIcons($bridge);
        }

        return $childHwnd;
    }

    /**
     * Call inside any .avis app (like avis_bootstrap.avis or symBrowser.avis) when its window loads
     * to automatically dock itself inside MDICLIENT as an MDI child window.
     */
    public static function attachLoadedWindowToMdi(object $bridge, int $hwndApp): bool
    {
        if ($hwndApp === 0) {
            return false;
        }

        $mdi = self::findIdeMdiHandles($bridge);
        if ($mdi['hwndClient'] === 0) {
            return false;
        }

        return self::attachHwndToMdiClient($bridge, $mdi['hwndClient'], $hwndApp);
    }

    public static function attachHwndToMdiClient(object $bridge, int $hwndClient, int $hwndChild): bool
    {
        if ($hwndClient === 0 || $hwndChild === 0) {
            return false;
        }

        // Strip WS_POPUP, apply WS_CHILD | WS_VISIBLE | WS_CLIPSIBLINGS + WS_EX_MDICHILD
        $style = (int) $bridge->callWin32('user32.dll', 'GetWindowLongA', array($hwndChild, self::GWL_STYLE));
        $style = ($style & ~self::WS_POPUP) | self::WS_CHILD | self::WS_VISIBLE | self::WS_CLIPSIBLINGS;
        $bridge->callWin32('user32.dll', 'SetWindowLongA', array($hwndChild, self::GWL_STYLE, $style));

        $exStyle = (int) $bridge->callWin32('user32.dll', 'GetWindowLongA', array($hwndChild, self::GWL_EXSTYLE));
        $bridge->callWin32('user32.dll', 'SetWindowLongA', array($hwndChild, self::GWL_EXSTYLE, $exStyle | self::WS_EX_MDICHILD));

        $bridge->callWin32('user32.dll', 'SetParent', array($hwndChild, $hwndClient));
        $bridge->callWin32('user32.dll', 'SetWindowPos', array($hwndChild, 0, 24, 24, 760, 520, 0x0060)); // SWP_FRAMECHANGED | SWP_SHOWWINDOW
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIACTIVATE, $hwndChild, 0));

        return true;
    }

    /**
     * @return array<int, int>
     */
    private static function snapshotTopWindows(object $bridge): array
    {
        $list = array();
        $scan = 0;
        while (true) {
            $scan = (int) $bridge->callWin32('user32.dll', 'FindWindowExA', array(0, $scan, 0, 0));
            if ($scan === 0) {
                break;
            }
            $list[] = $scan;
        }
        return $list;
    }
}
