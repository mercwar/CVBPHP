<?php
declare(strict_types=1);

class CvbProjectRunner
{
    /** @var array<string, object> */
    public static array $runningChildForms = [];

    /**
     * Spawns the active project's form inside the live MDI container ($ideForm->hwndMdiClient)
     * and executes its OnBoot / Load lifecycle handler.
     */
    public static function runActiveProjectInMdi(object $ideForm): ?object
    {
        $bridge     = $ideForm->bridge;
        $cvbphpRoot = dirname(__DIR__);
        $datPath    = $cvbphpRoot . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'ide_settings.dat';

        $relProject = 'data' . DIRECTORY_SEPARATOR . 'HelloWorld' . DIRECTORY_SEPARATOR . 'frmHello.proc.ini';
        if (is_file($datPath)) {
            foreach (file($datPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if (str_starts_with(trim($line), 'active_user_project=')) {
                    $val = trim(substr(trim($line), strlen('active_user_project=')));
                    if ($val !== '') {
                        $relProject = str_replace(['/', chr(92)], DIRECTORY_SEPARATOR, $val);
                    }
                    break;
                }
            }
        }

        $procIniPath = $cvbphpRoot . DIRECTORY_SEPARATOR . ltrim($relProject, '/' . chr(92));
        if (!is_file($procIniPath)) {
            $bridge->callWin32('user32.dll', 'MessageBoxA', [
                $ideForm->hwndMdiFrame ?: $ideForm->hwnd,
                "Project file not found:\r\n{$procIniPath}",
                'CVBPHP Run Error',
                16,
            ]);
            return null;
        }

        $baseDir  = dirname($procIniPath);
        $procIni  = parse_ini_file($procIniPath, true, INI_SCANNER_RAW) ?: [];
        $formName = (string) ($procIni['ProcLink']['FormName'] ?? pathinfo($procIniPath, PATHINFO_FILENAME));

        // If already running inside MDICLIENT, bring it to front and refresh
        if (isset(self::$runningChildForms[$formName])) {
            $existing = self::$runningChildForms[$formName];
            if ($existing->hwnd !== 0 && $bridge->callWin32('user32.dll', 'IsWindow', [$existing->hwnd]) !== 0) {
                $bridge->callWin32('user32.dll', 'ShowWindow', [$existing->hwnd, 9]);
                $bridge->callWin32('user32.dll', 'BringWindowToTop', [$existing->hwnd]);
                return $existing;
            }
        }

        $filesMeta  = is_array($procIni['LinkedFiles'] ?? null) ? $procIni['LinkedFiles'] : [];
        $iniPath    = $baseDir . DIRECTORY_SEPARATOR . ($filesMeta['MasterIni'] ?? ($formName . '.ini'));
        $cookiePath = $baseDir . DIRECTORY_SEPARATOR . ($filesMeta['Cookie'] ?? ($formName . '.cvbf'));
        $codePath   = $baseDir . DIRECTORY_SEPARATOR . str_replace(['/', chr(92)], DIRECTORY_SEPARATOR, (string) ($filesMeta['CodePage'] ?? ($formName . '.code.php')));

        $masterIni = is_file($iniPath) ? (parse_ini_file($iniPath, true, INI_SCANNER_RAW) ?: []) : [];
        $cookie    = CvbCookieStore::loadFromFile($cookiePath, $formName);
        $winProcId = (int) ($procIni['WindowProc']['ProcId'] ?? 7001);

        $childForm = new class($ideForm->DLL, $formName, $ideForm->bridgeDll, $bridge, $cookiePath, $cookie) {
            public object $DLL;
            public string $name;
            public string $bridgeDll;
            public CvbWin32Bridge $bridge;
            public string $cookiePath;

            /** @var array<string, mixed> */
            public array $cookieData;

            public int $hwnd = 0;
            public int $hwndMdiFrame = 0;
            public int $hwndMdiClient = 0;
            public int $hMenuBar = 0;

            /** @var array<string, mixed> */
            public array $properties = [];

            /** @var array<string, array<string, mixed>> */
            public array $controls = [];

            /** @var array<string, int> */
            public array $childHwnds = [];

            /** @var array<int, array<string, mixed>> */
            public array $procTable = [];

            /**
             * @param array<string, mixed> $cookieData
             */
            public function __construct(
                object $DLL,
                string $name,
                string $bridgeDll,
                CvbWin32Bridge $bridge,
                string $cookiePath,
                array $cookieData
            ) {
                $this->DLL        = $DLL;
                $this->name       = $name;
                $this->bridgeDll  = $bridgeDll;
                $this->bridge     = $bridge;
                $this->cookiePath = $cookiePath;
                $this->cookieData = $cookieData;
            }

            public function saveCookie(): void
            {
                $rectPtr = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [16]);
                $ptPtr   = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', [8]);
                CvbCookieStore::saveLiveFormToFile($this, $this->bridge, $rectPtr, $ptPtr);
                $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$ptPtr]);
                $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', [$rectPtr]);
            }
        };

        $childForm->hwndMdiFrame  = $ideForm->hwndMdiFrame;
        $childForm->hwndMdiClient = $ideForm->hwndMdiClient;
        $childForm->properties    = is_array($masterIni[$formName] ?? null) ? $masterIni[$formName] : [];

        foreach (($cookie['controls'] ?? []) as $ctrlName => $ctrlMeta) {
            $secProps = is_array($masterIni[$ctrlName] ?? null) ? $masterIni[$ctrlName] : [];
            $childForm->controls[$ctrlName] = array_merge($secProps, [
                'win_class' => $ctrlMeta['win_class'],
                'proc_id'   => $ctrlMeta['proc_id'],
                'rect'      => $ctrlMeta['rect'],
                'Text'      => (string) ($ctrlMeta['value'] !== '' ? $ctrlMeta['value'] : ($secProps['Text'] ?? '')),
                'Caption'   => (string) ($ctrlMeta['value'] !== '' ? $ctrlMeta['value'] : ($secProps['Caption'] ?? '')),
            ]);
        }

        if (is_file($codePath)) {
            require_once $codePath;
        }

        $hInst      = $bridge->callWin32('kernel32.dll', 'GetModuleHandleA', [0]);
        $geom       = $cookie['calculated_geometry'];
        $childTitle = (string) ($childForm->properties['Caption'] ?? $formName) . ' [RUNNING]';

        $childForm->hwnd = $bridge->callWin32('user32.dll', 'CreateWindowExA', [
            CvbWin32Bridge::WS_EX_MDICHILD,
            'STATIC',
            $childTitle,
            CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_VISIBLE | CvbWin32Bridge::WS_OVERLAPPEDWINDOW | CvbWin32Bridge::WS_CLIPCHILDREN | CvbWin32Bridge::SS_NOTIFY,
            (int) ($geom['left'] ?? 60),
            (int) ($geom['top'] ?? 60),
            (int) ($geom['outer_width'] ?? 436),
            (int) ($geom['outer_height'] ?? 279),
            $ideForm->hwndMdiClient,
            $winProcId,
            $hInst,
            0,
        ]);

        foreach ($childForm->controls as $cName => $cData) {
            $r      = $cData['rect'];
            $wClass = (string) $cData['win_class'];
            $text   = (string) ($cData['Text'] !== '' ? $cData['Text'] : $cData['Caption']);
            $style  = CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_VISIBLE | CvbWin32Bridge::WS_TABSTOP;

            if ($wClass === 'EDIT') {
                $style |= CvbWin32Bridge::WS_BORDER | CvbWin32Bridge::ES_AUTOHSCROLL;
            } elseif ($wClass === 'STATIC') {
                $style |= CvbWin32Bridge::SS_NOTIFY;
            }

            $childForm->childHwnds[$cName] = $bridge->callWin32('user32.dll', 'CreateWindowExA', [
                0,
                $wClass,
                $text,
                $style,
                (int) $r['x'],
                (int) $r['y'],
                (int) $r['w'],
                (int) $r['h'],
                $childForm->hwnd,
                (int) $cData['proc_id'],
                $hInst,
                0,
            ]);
        }

        foreach ($childForm->childHwnds as $cName => $cHwnd) {
            if ($cHwnd !== 0) {
                $ideForm->runtimeChildForms[$cHwnd] = $childForm;
                $ideForm->runtimeChildCtrls[$cHwnd] = $cName;
            }
        }
        if ($childForm->hwnd !== 0) {
            $ideForm->runtimeChildWindows[$childForm->hwnd] = $childForm;
        }

        $bootFn = (string) ($procIni['LifecycleHooks']['OnBoot'] ?? ($formName . '_Load'));
        if (function_exists($bootFn)) {
            $bootFn($ideForm->DLL, $childForm);
        }

        $bridge->callWin32('user32.dll', 'ShowWindow', [$childForm->hwnd, 1]);
        $bridge->callWin32('user32.dll', 'UpdateWindow', [$childForm->hwnd]);

        self::$runningChildForms[$formName] = $childForm;
        return $childForm;
    }
}
