<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWin32Bridge.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbCookieStore.php';

class CvbResourceProcessor
{
    public const RES_PROC_MAP   = 'RES_PROC_MAP';
    public const RES_PROP_INI   = 'RES_PROP_INI';
    public const RES_STRUCT_CVB = 'RES_STRUCT_CVB';
    public const RES_UI_JSON    = 'RES_UI_JSON';
    public const RES_BIN_FRX    = 'RES_BIN_FRX';
    public const RES_COOKIE     = 'RES_COOKIE';
    public const RES_CODE_PHP   = 'RES_CODE_PHP';

    private CvbIdeApp $app;
    public CvbWin32Bridge $bridge;

    /** @var array<string, array{type: string, path: string, size: int, mtime: int, payload: mixed}> */
    public array $mountedResources = [];

    /** @var array<string, array{form: object, proc_table: array<int, array<string, mixed>>, cookie: array<string, mixed>}> */
    public array $activeSessions = [];

    /** @var array<int, array<string, mixed>> */
    public array $procTable = [];

    /** @var array<int, int> */
    public array $commandToProcId = [];

    public function __construct(CvbIdeApp $app)
    {
        $this->app    = $app;
        $this->bridge = new CvbWin32Bridge($app->v14Root);
    }

    /**
     * @return array{form: object, proc_table: array<int, array<string, mixed>>, cookie: array<string, mixed>}
     */
    public function mountAndExecute(string $procIniPath, bool $spawnWindow = true): array
    {
        $baseDir   = dirname($procIniPath);
        $procIni   = parse_ini_file($procIniPath, true, INI_SCANNER_RAW);
        $procIni   = is_array($procIni) ? $procIni : [];
        $formName  = (string) ($procIni['ProcLink']['FormName'] ?? pathinfo($procIniPath, PATHINFO_FILENAME));
        $bridgeDll = (string) ($procIni['ProcLink']['BridgeDll'] ?? 'cbord.dll');
        $menuDll   = (string) ($procIni['ProcLink']['MenuDll'] ?? 'avis_menu.dll');
        $filesMeta = is_array($procIni['LinkedFiles'] ?? null) ? $procIni['LinkedFiles'] : [];

        $this->registerResource($formName . '.proc', self::RES_PROC_MAP, $procIniPath, $procIni);

        $resourceMap = [
            'MasterIni' => [self::RES_PROP_INI,   $formName . '.ini'],
            'FormLang'  => [self::RES_STRUCT_CVB, $formName . '.cvb'],
            'FrxJson'   => [self::RES_UI_JSON,    $formName . '.frx.json'],
            'FrxBinary' => [self::RES_BIN_FRX,    $formName . '.frx'],
            'Cookie'    => [self::RES_COOKIE,     $formName . '.cvbf'],
            'CodePage'  => [self::RES_CODE_PHP,   $formName . '.code.php'],
        ];

        foreach ($resourceMap as $iniKey => [$resType, $defaultFile]) {
            $rel      = trim((string) ($filesMeta[$iniKey] ?? '')) ?: $defaultFile;
            $fullPath = $baseDir . DIRECTORY_SEPARATOR . str_replace(['/', chr(92)], DIRECTORY_SEPARATOR, $rel);
            $this->registerResource($formName . '.' . $iniKey, $resType, $fullPath, null);
        }

        $cookiePath = (string) $this->mountedResources[$formName . '.Cookie']['path'];
        $cookie     = CvbCookieStore::loadFromFile($cookiePath, $formName);
        $this->mountedResources[$formName . '.Cookie']['payload'] = $cookie;

        $this->procTable       = [];
        $this->commandToProcId = [];
        $winProcSec            = is_array($procIni['WindowProc'] ?? null) ? $procIni['WindowProc'] : [];
        $winProcId             = (int) ($winProcSec['ProcId'] ?? 7001);

        $this->procTable[$winProcId] = [
            'proc_id'   => $winProcId,
            'kind'      => 'window',
            'target'    => $formName,
            'win_class' => (string) ($winProcSec['WinClass'] ?? 'STATIC'),
            'symbol'    => (string) ($winProcSec['Symbol'] ?? ('FormWndProc_' . $formName)),
            'router'    => (string) ($winProcSec['PhpRouter'] ?? ($formName . '_OnEvent')),
        ];

        foreach (($procIni['ControlProcs'] ?? []) as $slotKey => $spec) {
            if (!str_starts_with((string) $slotKey, 'Slot')) {
                continue;
            }
            $p   = array_map('trim', explode(';', (string) $spec));
            $pId = (int) ($p[0] ?? 0);
            if ($pId > 0) {
                $this->procTable[$pId] = [
                    'proc_id'   => $pId,
                    'kind'      => 'control',
                    'target'    => $p[1] ?? 'Control1',
                    'cvb_type'  => $p[2] ?? 'CVB.Label',
                    'win_class' => $p[3] ?? 'STATIC',
                    'symbol'    => $p[4] ?? '',
                    'router'    => $p[5] ?? '',
                ];
                $this->commandToProcId[$pId] = $pId;
            }
        }

        foreach (($procIni['MenuProcs'] ?? []) as $mKey => $spec) {
            if (!str_starts_with((string) $mKey, 'Menu')) {
                continue;
            }
            $p     = array_map('trim', explode(';', (string) $spec));
            $pId   = (int) ($p[0] ?? 0);
            $cmdId = (int) ($p[4] ?? 0);
            if ($pId > 0) {
                $this->procTable[$pId] = [
                    'proc_id' => $pId,
                    'kind'    => 'menu',
                    'target'  => $p[1] ?? 'mnuItem',
                    'symbol'  => $p[2] ?? '',
                    'router'  => $p[3] ?? '',
                    'cmd_id'  => $cmdId,
                ];
                if ($cmdId > 0) {
                    $this->commandToProcId[$cmdId] = $pId;
                }
            }
        }

        $masterIni = is_array($this->mountedResources[$formName . '.MasterIni']['payload'] ?? null)
            ? $this->mountedResources[$formName . '.MasterIni']['payload']
            : [];
        $codePath  = (string) $this->mountedResources[$formName . '.CodePage']['path'];

        $form = new class($this->app->DLL, $formName, $bridgeDll, $this->bridge, $cookiePath, $cookie) {
            public object $DLL;
            public string $name;
            public string $bridgeDll;
            public CvbWin32Bridge $bridge;
            public string $cookiePath;

            /** @var array<string, mixed> */
            public array $cookieData;

            /** @var array<string, mixed> */
            public array $masterIni = [];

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

            /** @var array<int, object> */
            public array $runtimeChildWindows = [];

            /** @var array<int, object> */
            public array $runtimeChildForms = [];

            /** @var array<int, string> */
            public array $runtimeChildCtrls = [];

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

        $form->masterIni  = $masterIni;
        $form->properties = is_array($masterIni[$formName] ?? null) ? $masterIni[$formName] : [];
        $form->procTable  = $this->procTable;

        foreach (($cookie['controls'] ?? []) as $ctrlName => $ctrlMeta) {
            $secProps = is_array($masterIni[$ctrlName] ?? null) ? $masterIni[$ctrlName] : [];
            $form->controls[$ctrlName] = array_merge($secProps, [
                'win_class' => $ctrlMeta['win_class'],
                'proc_id'   => $ctrlMeta['proc_id'],
                'rect'      => $ctrlMeta['rect'],
                'Text'      => (string) ($ctrlMeta['value'] !== '' ? $ctrlMeta['value'] : ($secProps['Text'] ?? '')),
                'Caption'   => (string) ($ctrlMeta['value'] !== '' ? $ctrlMeta['value'] : ($secProps['Caption'] ?? '')),
            ]);
        }

        $DLL = $this->app->DLL;
        require_once $codePath;

        if ($spawnWindow) {
            $childGeom = $cookie['calculated_geometry'];
            $frameGeom = $cookie['mdi_frame_geometry'];
            $this->bridge->spawnFormWindow($form, $childGeom, $winProcId, $menuDll, $frameGeom);
        }

        $bootFn = (string) ($procIni['LifecycleHooks']['OnBoot'] ?? ($formName . '_Load'));
        if (function_exists($bootFn)) {
            $bootFn($DLL, $form);
        }

        if ($spawnWindow) {
            $this->bridge->callWin32('user32.dll', 'InvalidateRect', [$form->hwnd, 0, 1]);
            $this->bridge->callWin32('user32.dll', 'UpdateWindow', [$form->hwnd]);
            $this->bridge->runMessageLoop($form);
        }

        $this->activeSessions[$formName] = [
'form'       => $form,
'proc_table' => $this->procTable,
'cookie'     => $form->cookieData,
];
return $this->activeSessions[$formName];
}
public function registerResource(string $slotKey, string $resType, string $filePath, mixed $preloadedPayload = null): void
{
$payload = $preloadedPayload;
if ($payload === null) {
$payload = match ($resType) {
self::RES_PROC_MAP, self::RES_PROP_INI => parse_ini_file($filePath, true, INI_SCANNER_RAW),
self::RES_UI_JSON, self::RES_COOKIE    => json_decode((string) file_get_contents($filePath), true),
default                                => (string) file_get_contents($filePath),
};
}
$this->mountedResources[$slotKey] = [
'type'    => $resType,
'path'    => $filePath,
'size'    => (int) filesize($filePath),
'mtime'   => (int) filemtime($filePath),
'payload' => $payload,
];
}
}