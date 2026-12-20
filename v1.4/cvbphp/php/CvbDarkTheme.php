<?php
declare(strict_types=1);

class CvbDarkTheme
{
    public const DWMWA_USE_IMMERSIVE_DARK_MODE = 20;
    public const GCLP_HBRBACKGROUND            = -10;

    // SysTreeView32 Color Messages
    public const TVM_SETBKCOLOR   = 0x111D;
    public const TVM_SETTEXTCOLOR = 0x111E;
    public const TVM_SETLINECOLOR = 0x1128;

    // Cool Dark Slate-Blue Palette (Win32 COLORREF = 0x00BBGGRR)
    public const COLOR_FRAME_BG    = 0x261E18; // #181E26 Deep cool slate
    public const COLOR_CLIENT_BG   = 0x332720; // #202733 Slate-blue workspace tint
    public const COLOR_HEADER_BG   = 0x453429; // #293445 Cool steel-blue header/menu
    public const COLOR_TEXT_MAIN   = 0xFFFFFF; // #FFFFFF Pure white font
    public const COLOR_TREE_LINE   = 0x554133; // #334155 Slate tree connector lines

    private static int $hFrameBrush = 0;
    private static int $hMdiClientBrush = 0;
    private static int $hHeaderBrush = 0;

    /**
     * Resolves an integer ordinal (MAKEINTRESOURCEA) in a Win32 DLL via AvisDll_LoadA + GetProcAddress
     * and invokes it via AvisDll_CallProc.
     *
     * @param array<int, int> $args
     */
    public static function callWin32Ordinal(CvbWin32Bridge $bridge, string $dllName, int $ordinal, array $args = array()): int
    {
        $hMod = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_LoadA', array($dllName));
        if ($hMod === 0) {
            return 0;
        }

        $fnGetProc = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Resolve', array('kernel32.dll', 'GetProcAddress'));
        if ($fnGetProc === 0) {
            return 0;
        }

        $gpArgsPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($gpArgsPtr, 0, $hMod));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($gpArgsPtr, 8, $ordinal));
        $fnTarget = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_CallProc', array($fnGetProc, 2, $gpArgsPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($gpArgsPtr));

        if ($fnTarget === 0) {
            return 0;
        }

        $argc = count($args);
        if ($argc === 0) {
            return (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_CallProc', array($fnTarget, 0, 0));
        }

        $argvPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($argc * 8));
        foreach (array_values($args) as $idx => $val) {
            $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($argvPtr, $idx * 8, (int) $val));
        }
        $ret = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_CallProc', array($fnTarget, $argc, $argvPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($argvPtr));

        return $ret;
    }

    /**
     * Enables Windows 11 native immersive dark mode for HMENU & #32768 popup menus
     * so Windows renders menu fonts in pure white (#FFFFFF) natively.
     */
    public static function enableAppDarkMenus(?CvbWin32Bridge $bridge = null): void
    {
        if ($bridge === null) {
            return;
        }
        self::callWin32Ordinal($bridge, 'uxtheme.dll', 135, array(2)); // SetPreferredAppMode(ForceDark)
        self::callWin32Ordinal($bridge, 'uxtheme.dll', 104, array());  // RefreshImmersiveColorPolicyState
        self::callWin32Ordinal($bridge, 'uxtheme.dll', 136, array());  // FlushMenuThemes
    }


    public static function applyToIde(object $form): void
    {
        $bridge     = $form->bridge;
        $hwndFrame  = (int) ($form->hwndMdiFrame ?? $form->hwnd ?? 0);
        $hwndClient = (int) ($form->hwndMdiClient ?? 0);

        self::enableAppDarkMenus($bridge);

        if ($hwndFrame !== 0) {
            self::enableDarkTitleBar($bridge, $hwndFrame);
            self::applyDarkExplorerTheme($bridge, $hwndFrame);

            $hFrame = self::getFrameBrush($bridge);
            if ($hFrame !== 0) {
                $bridge->callWin32('user32.dll', 'SetClassLongPtrA', array($hwndFrame, self::GCLP_HBRBACKGROUND, $hFrame));
            }
            $bridge->callWin32('user32.dll', 'DrawMenuBar', array($hwndFrame));
        }

        if ($hwndClient !== 0) {
            self::applyDarkExplorerTheme($bridge, $hwndClient);
            $hClient = self::getClientBrush($bridge);
            if ($hClient !== 0) {
                $bridge->callWin32('user32.dll', 'SetClassLongPtrA', array($hwndClient, self::GCLP_HBRBACKGROUND, $hClient));
            }
            $bridge->callWin32('user32.dll', 'InvalidateRect', array($hwndClient, 0, 1));
        }

        if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
            $sb   = $form->tabSidebar;
            $hTab = (int) ($sb->hTab ?? 0);
            if ($hTab !== 0) {
                $bridge->callWin32('user32.dll', 'ShowWindow', array($hTab, 5));
                $bridge->callWin32('user32.dll', 'InvalidateRect', array($hTab, 0, 1));
            }
            foreach ($sb->panels as $panel) {
                $hTree   = (int) ($panel->hTree ?? 0);
                $hHeader = (int) ($panel->hHeader ?? 0);
                if ($hTree !== 0) {
                    self::applyDarkTreeView($bridge, $hTree);
                }
                if ($hHeader !== 0) {
                    self::applyDarkExplorerTheme($bridge, $hHeader);
                }
            }
        }
    }

    public static function applyDarkTreeView(CvbWin32Bridge $bridge, int $hTree): void
    {
        if ($hTree === 0) {
            return;
        }
        self::applyDarkExplorerTheme($bridge, $hTree);
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hTree, self::TVM_SETBKCOLOR, 0, self::COLOR_FRAME_BG));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hTree, self::TVM_SETTEXTCOLOR, 0, self::COLOR_TEXT_MAIN));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hTree, self::TVM_SETLINECOLOR, 0, self::COLOR_TREE_LINE));
        $bridge->callWin32('user32.dll', 'InvalidateRect', array($hTree, 0, 1));
    }

    public static function enableDarkTitleBar(CvbWin32Bridge $bridge, int $hwnd): void
    {
        if ($hwnd === 0) {
            return;
        }
        $valPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(4));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($valPtr, 0, 1));
        $bridge->callWin32('dwmapi.dll', 'DwmSetWindowAttribute', array($hwnd, self::DWMWA_USE_IMMERSIVE_DARK_MODE, $valPtr, 4));
        $bridge->callWin32('dwmapi.dll', 'DwmSetWindowAttribute', array($hwnd, 19, $valPtr, 4));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($valPtr));
    }

    public static function applyDarkExplorerTheme(CvbWin32Bridge $bridge, int $hwnd): void
    {
        if ($hwnd === 0) {
            return;
        }
        $themePtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8ToWideAlloc', array('DarkMode_Explorer'));
        if ($themePtr !== 0) {
            $bridge->callWin32('uxtheme.dll', 'SetWindowTheme', array($hwnd, $themePtr, 0));
            $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($themePtr));
        }
    }

    public static function getHeaderBrush(CvbWin32Bridge $bridge): int
    {
        if (self::$hHeaderBrush === 0) {
            self::$hHeaderBrush = (int) $bridge->callWin32('gdi32.dll', 'CreateSolidBrush', array(self::COLOR_HEADER_BG));
        }
        return self::$hHeaderBrush;
    }

    public static function getFrameBrush(CvbWin32Bridge $bridge): int
    {
        if (self::$hFrameBrush === 0) {
            self::$hFrameBrush = (int) $bridge->callWin32('gdi32.dll', 'CreateSolidBrush', array(self::COLOR_FRAME_BG));
        }
        return self::$hFrameBrush;
    }

    public static function getClientBrush(CvbWin32Bridge $bridge): int
    {
        if (self::$hMdiClientBrush === 0) {
            self::$hMdiClientBrush = (int) $bridge->callWin32('gdi32.dll', 'CreateSolidBrush', array(self::COLOR_CLIENT_BG));
        }
        return self::$hMdiClientBrush;
    }
}
