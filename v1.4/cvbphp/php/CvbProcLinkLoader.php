<?php
declare(strict_types=1);

require_once __DIR__ . '/CvbLanguageCompiler.php';
require_once __DIR__ . '/CvbRuntimeCookie.php';
require_once __DIR__ . '/CvbFrxResolver.php';

class CvbProcLinkLoader
{
    public const WS_OVERLAPPEDWINDOW = 0x00CF0000;
    public const WS_VISIBLE          = 0x10000000;
    public const WS_CHILD            = 0x40000000;
    public const WS_TABSTOP          = 0x00010000;
    public const WS_BORDER           = 0x00800000;
    public const SW_SHOW             = 5;
    public const WM_COMMAND          = 0x0111;
    public const WM_CONTEXTMENU      = 0x007B;
    public const WM_SIZE             = 0x0005;
    public const WM_CLOSE            = 0x0010;

    private CvbIdeApp $app;
    private CvbLanguageCompiler $compiler;
    private CvbRuntimeCookie $cookieEngine;
    private CvbFrxResolver $frx;

    /** @var array<int, array<string, mixed>> */
    public array $procTable = [];

    /** @var array<int, int> */
    public array $commandToProcId = [];

    public function __construct(CvbIdeApp $app)
    {
        $this->app          = $app;
        $this->compiler     = new CvbLanguageCompiler($app);
        $this->cookieEngine = new CvbRuntimeCookie($app);
        $this->frx          = new CvbFrxResolver();
    }

    /**
     * @return array{proc_ini: array<string, mixed>, cookie: array<string, mixed>, form: object, proc_table: array<int, array<string, mixed>>}
     */
    public function loadFromProcFile(string $procIniPath, bool $createLiveWindow = true): array
    {
        $procIni    = parse_ini_file($procIniPath, true, INI_SCANNER_RAW);
        $baseDir    = dirname($procIniPath);
        $linkMeta   = $procIni['ProcLink'];
        $filesMeta  = $procIni['LinkedFiles'];
        $winProcSec = $procIni['WindowProc'];
        $hooksSec   = $procIni['LifecycleHooks'];

        $formName  = (string) $linkMeta['FormName'];
        $bridgeDll = (string) $linkMeta['BridgeDll'];
        $autoCook  = ((int) $linkMeta['AutoCookie']) === 1;

        $masterIniPath = $this->resolveRelative($baseDir, (string) $filesMeta['MasterIni']);
        $formLangPath  = $this->resolveRelative($baseDir, (string) $filesMeta['FormLang']);
        $frxJsonPath   = $this->resolveRelative($baseDir, (string) $filesMeta['FrxJson']);
        $cookiePath    = $this->resolveRelative($baseDir, (string) $filesMeta['Cookie']);
        $codePhpPath   = $this->resolveRelative($baseDir, (string) $filesMeta['CodePage']);

        $this->procTable       = [];
        $this->commandToProcId = [];

        $winProcId = (int) $winProcSec['ProcId'];
        $this->procTable[$winProcId] = [
            'proc_id'   => $winProcId,
            'kind'      => 'window',
            'target'    => $formName,
            'win_class' => (string) $winProcSec['WinClass'],
            'symbol'    => (string) $winProcSec['Symbol'],
            'router'    => (string) $winProcSec['PhpRouter'],
            'subclass'  => 1,
        ];

        foreach (($procIni['ControlProcs'] ?? []) as $slotKey => $spec) {
            if (!str_starts_with((string) $slotKey, 'Slot')) {
                continue;
            }
            $p   = array_map('trim', explode(';', (string) $spec));
            $pId = (int) $p[0];
            $this->procTable[$pId] = [
                'proc_id'   => $pId,
                'kind'      => 'control',
                'target'    => $p[1],
                'cvb_type'  => $p[2],
                'win_class' => $p[3],
                'symbol'    => $p[4],
                'router'    => $p[5],
                'subclass'  => (int) $p[6],
            ];
            $this->commandToProcId[$pId] = $pId;
        }

        foreach (($procIni['MenuProcs'] ?? []) as $mKey => $spec) {
            if (!str_starts_with((string) $mKey, 'Menu')) {
                continue;
            }
            $p     = array_map('trim', explode(';', (string) $spec));
            $pId   = (int) $p[0];
            $cmdId = (int) $p[4];
            $this->procTable[$pId] = [
                'proc_id' => $pId,
                'kind'    => 'menu',
                'target'  => $p[1],
                'symbol'  => $p[2],
                'router'  => $p[3],
                'cmd_id'  => $cmdId,
            ];
            if ($cmdId > 0) {
                $this->commandToProcId[$cmdId] = $pId;
            }
        }

        foreach (($procIni['ContextProcs'] ?? []) as $cKey => $spec) {
            if (!str_starts_with((string) $cKey, 'Ctx')) {
                continue;
            }
            $p     = array_map('trim', explode(';', (string) $spec));
            $pId   = (int) $p[0];
            $cmdId = (int) $p[5];
            $this->procTable[$pId] = [
                'proc_id' => $pId,
                'kind'    => 'context_menu',
                'target'  => $p[1],
                'owner'   => $p[2],
                'symbol'  => $p[3],
                'router'  => $p[4],
                'cmd_id'  => $cmdId,
            ];
            if ($cmdId > 0) {
                $this->commandToProcId[$cmdId] = $pId;
            }
        }

        $cookie = $autoCook ? $this->cookieEngine->loadIfValid($cookiePath, $frxJsonPath, $codePhpPath) : null;
        if ($cookie === null) {
            $compiled = $this->compiler->compileCvbFile($formLangPath, $masterIniPath);
            $cookie   = $compiled['cookie'];
        }

        $masterIni = parse_ini_file($masterIniPath, true, INI_SCANNER_RAW);
        $formProps = $masterIni[$formName];

        $form = new class($this->app->DLL, $formName, $bridgeDll) {
            public object $DLL;
            public string $name;
            public string $bridgeDll;
            public int $hwnd = 0;

            /** @var array<string, mixed> */
            public array $properties = [];

            /** @var array<string, array<string, mixed>> */
            public array $controls = [];

            /** @var array<string, int> */
            public array $childHwnds = [];

            /** @var array<int, array<string, mixed>> */
            public array $procTable = [];

            public function __construct(object $DLL, string $name, string $bridgeDll)
            {
                $this->DLL       = $DLL;
                $this->name      = $name;
                $this->bridgeDll = $bridgeDll;
            }
        };

        $form->properties = $formProps;
        $form->procTable  = $this->procTable;

        foreach ($cookie['controls'] as $ctrlName => $ctrlMeta) {
            $secProps = $masterIni[$ctrlName];
            $form->controls[$ctrlName] = array_merge($secProps, [
                'win_class' => $ctrlMeta['win_class'],
                'proc_id'   => $ctrlMeta['proc_id'],
                'rect'      => $ctrlMeta['rect'],
                'Text'      => (string) ($ctrlMeta['value'] !== '' ? $ctrlMeta['value'] : ($secProps['Text'] ?? '')),
                'Caption'   => (string) ($ctrlMeta['value'] !== '' ? $ctrlMeta['value'] : ($secProps['Caption'] ?? '')),
            ]);
        }

        $DLL = $this->app->DLL;
        require_once $codePhpPath;

        if ($createLiveWindow) {
            $geom     = $cookie['calculated_geometry'];
            $winClass = (string) $winProcSec['WinClass'];
            $caption  = (string) $formProps['Caption'];
            $left     = (int) $geom['left'];
            $top      = (int) $geom['top'];
            $outerW   = (int) $geom['outer_width'];
            $outerH   = (int) $geom['outer_height'];

            $form->hwnd = (int) AvisRuntime::callDll($bridgeDll, 'CreateWindowExW', [
                0,
                $winClass,
                $caption,
                self::WS_OVERLAPPEDWINDOW | self::WS_VISIBLE,
                $left,
                $top,
                $outerW,
                $outerH,
                0,
                0,
                0,
                $winProcId,
            ]);

            foreach ($form->controls as $cName => $cData) {
                $r      = $cData['rect'];
                $pId    = (int) $cData['proc_id'];
                $wClass = (string) $cData['win_class'];
                $text   = (string) ($cData['Text'] !== '' ? $cData['Text'] : $cData['Caption']);
                $cStyle = self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP;
                if ($wClass === 'EDIT') {
                    $cStyle |= self::WS_BORDER;
                }

                $hwndChild = (int) AvisRuntime::callDll($bridgeDll, 'CreateWindowExW', [
                    0,
                    $wClass,
                    $text,
                    $cStyle,
                    (int) $r['x'],
                    (int) $r['y'],
                    (int) $r['w'],
                    (int) $r['h'],
                    $form->hwnd,
                    $pId,
                    0,
                    0,
                ]);
                $form->childHwnds[$cName] = $hwndChild;
            }

            if ($form->hwnd !== 0) {
                AvisRuntime::callDll($bridgeDll, 'ShowWindow', [$form->hwnd, self::SW_SHOW]);
                AvisRuntime::callDll($bridgeDll, 'UpdateWindow', [$form->hwnd]);
            }
        }

        $bootFn = (string) $hooksSec['OnBoot'];
        if (function_exists($bootFn)) {
            $bootFn($DLL, $form);
        }

        return [
            'proc_ini'   => $procIni,
            'cookie'     => $cookie,
            'form'       => $form,
            'proc_table' => $this->procTable,
        ];
    }

    public function dispatchMessage(object $form, int $uMsg, int $wParam, int $lParam): bool
    {
        $DLL = $this->app->DLL;

        if ($uMsg === self::WM_COMMAND) {
            $idOrProc = $wParam & 0xFFFF;
            $procId   = $this->commandToProcId[$idOrProc] ?? $idOrProc;
            $slot     = $this->procTable[$procId] ?? null;

            if ($slot !== null && function_exists((string) $slot['router'])) {
                ($slot['router'])($DLL, $form, 'Click', []);
return true;
}
}
if ($uMsg === self::WM_CONTEXTMENU) {
$x  = $lParam & 0xFFFF;
$y  = ($lParam >> 16) & 0xFFFF;
$fn = $form->name . '_ContextMenu';
if (function_exists($fn)) {
$fn($DLL, $form, $x, $y);
return true;
}
}
if ($uMsg === self::WM_SIZE) {
$w  = $lParam & 0xFFFF;
$h  = ($lParam >> 16) & 0xFFFF;
$fn = $form->name . '_Resize';
if (function_exists($fn)) {
$fn($DLL, $form, $w, $h);
return true;
}
}
if ($uMsg === self::WM_CLOSE) {
$cancel = 0;
$fn     = $form->name . '_Unload';
if (function_exists($fn)) {
$fn($DLL, $form, $cancel);
}
return $cancel === 0;
}
return false;
}
private function resolveRelative(string $baseDir, string $relPath): string
{
$norm = str_replace(['/', '\'], DIRECTORY_SEPARATOR, ltrim($relPath, '/\'));
return $baseDir . DIRECTORY_SEPARATOR . $norm;
}
}