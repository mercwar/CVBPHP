<?php
declare(strict_types=1);

class CvbWindowTracker
{
    public const FG_NS_USER   = 0;
    public const FG_NS_GDI    = 1;
    public const FG_NS_KERNEL = 2;
    public const FG_NS_MODULE = 3;
    public const FG_NS_REG    = 4;
    public const FG_NS_ID64   = 5;

    private static bool $engineReady = false;

    /** @var array<string, array{key: string, title: string, kind: string, filePath: string, hwnd: int, hwndEditor: int, iconType: string}> */
    public static array $windows = array();

    public static function ensureEngine(CvbWin32Bridge $bridge): void
    {
        if (self::$engineReady) {
            return;
        }
        $ready = (int) $bridge->callRedist('avis_tracker.dll', 'AvisTrack_IsReady', array());
        if ($ready === 0) {
            $bridge->callRedist('avis_tracker.dll', 'InitTrackerEngine', array());
        }
        self::$engineReady = true;
    }

    public static function register(
        CvbWin32Bridge $bridge,
        string $key,
        string $title,
        string $kind,
        string $filePath,
        int $hwnd,
        int $hwndEditor = 0,
        string $iconType = 'code'
    ): void {
        self::ensureEngine($bridge);

        // AVIS_TRACK_API uint64_t AvisTrack_BindGuidA(const char* guidOrName, uint64_t targetHandle)
        $bridge->callRedist('avis_tracker.dll', 'AvisTrack_BindGuidA', array($key, $hwnd));
        if ($hwndEditor !== 0) {
            $bridge->callRedist('avis_tracker.dll', 'AvisTrack_BindGuidA', array($key . '::editor', $hwndEditor));
        }

        self::$windows[$key] = array(
            'key'        => $key,
            'title'      => $title,
            'kind'       => $kind,
            'filePath'   => $filePath,
            'hwnd'       => $hwnd,
            'hwndEditor' => $hwndEditor,
            'iconType'   => $iconType,
        );
    }

    public static function unregister(CvbWin32Bridge $bridge, string $key): void
    {
        self::ensureEngine($bridge);
        // AVIS_TRACK_API int AvisTrack_UnbindGuidA(const char* guidOrName)
        $bridge->callRedist('avis_tracker.dll', 'AvisTrack_UnbindGuidA', array($key));
        $bridge->callRedist('avis_tracker.dll', 'AvisTrack_UnbindGuidA', array($key . '::editor'));
        unset(self::$windows[$key]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByKey(CvbWin32Bridge $bridge, string $key): ?array
    {
        self::ensureEngine($bridge);

        // AVIS_TRACK_API uint64_t AvisTrack_ResolveGuidA(const char* guidOrName)
        $resolvedHwnd = (int) $bridge->callRedist('avis_tracker.dll', 'AvisTrack_ResolveGuidA', array($key));
        if ($resolvedHwnd === 0 && isset(self::$windows[$key])) {
            $resolvedHwnd = (int) self::$windows[$key]['hwnd'];
        }

        if ($resolvedHwnd === 0 || $bridge->callWin32('user32.dll', 'IsWindow', array($resolvedHwnd)) === 0) {
            self::unregister($bridge, $key);
            return null;
        }

        if (isset(self::$windows[$key])) {
            self::$windows[$key]['hwnd'] = $resolvedHwnd;
            return self::$windows[$key];
        }

        return null;
    }

    public static function activateWindow(CvbWin32Bridge $bridge, int $hwndClient, int $hwndChild): void
    {
        if ($hwndChild === 0) {
            return;
        }
        if ($bridge->callWin32('user32.dll', 'IsIconic', array($hwndChild)) !== 0) {
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, 0x0223, $hwndChild, 0)); // WM_MDIRESTORE
        }
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, 0x0222, $hwndChild, 0)); // WM_MDIACTIVATE
        $bridge->callWin32('user32.dll', 'SetFocus', array($hwndChild));
    }

    /**
     * @return array<string, array{key: string, title: string, kind: string, filePath: string, hwnd: int, hwndEditor: int, iconType: string}>
     */
    public static function getLiveWindows(CvbWin32Bridge $bridge): array
    {
        foreach (array_keys(self::$windows) as $k) {
            self::findByKey($bridge, $k);
        }
        return self::$windows;
    }
}
