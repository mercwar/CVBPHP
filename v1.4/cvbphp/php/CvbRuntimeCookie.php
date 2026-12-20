<?php
declare(strict_types=1);

class CvbRuntimeCookie
{
    public const COOKIE_FORMAT = 'CVBPHP-RUNTIME-CVBF-1.4';

    private CvbIdeApp $app;

    public function __construct(CvbIdeApp $app)
    {
        $this->app = $app;
    }

    /**
     * @param array<string, mixed> $frxJsonDoc
     * @param array<string, mixed> $liveOverrides
     * @return array<string, mixed>
     */
    public function calculateAndSave(
        string $cvbfOutPath,
        array $frxJsonDoc,
        string $codePhpPath,
        array $liveOverrides = []
    ): array {
        $winNode  = $frxJsonDoc['window'];
        $winProps = $winNode['properties'];
        $winProc  = $winNode['proc'];
        $attrs    = $winNode['attributes'];

        $clientW = (int) ($liveOverrides['ClientWidth'] ?? $winProps['ClientWidth']);
        $clientH = (int) ($liveOverrides['ClientHeight'] ?? $winProps['ClientHeight']);
        $left    = (int) ($liveOverrides['Left'] ?? $winProps['Left']);
        $top     = (int) ($liveOverrides['Top'] ?? $winProps['Top']);
        $dpiMode = (int) ($winProps['DpiAwareness'] ?? 2);

        $outerW = $clientW + 16;
        $outerH = $clientH + 59;

        $procTable    = [];
        $controlState = [];

        $winProcId = (int) $winProc['proc_id'];
        $procTable[(string) $winProcId] = [
            'target' => (string) $winNode['name'],
            'symbol' => (string) $winProc['proc_symbol'],
            'router' => (string) $winProc['php_dispatch'],
        ];

        foreach ($frxJsonDoc['controls'] as $ctrl) {
            $cName  = (string) $ctrl['name'];
            $cProps = $ctrl['properties'];
            $cProc  = $ctrl['proc'];
            $pId    = (int) $cProc['proc_id'];

            $procTable[(string) $pId] = [
                'target' => $cName,
                'symbol' => (string) $cProc['proc_symbol'],
                'router' => (string) $cProc['php_dispatch'],
            ];

            $controlState[$cName] = [
                'win_class' => (string) $ctrl['win_class'],
                'proc_id'   => $pId,
                'rect'      => [
                    'x' => (int) ($cProps['Left'] ?? 0),
                    'y' => (int) ($cProps['Top'] ?? 0),
                    'w' => (int) ($cProps['Width'] ?? 100),
                    'h' => (int) ($cProps['Height'] ?? 24),
                ],
                'tab_index' => (int) ($cProps['TabIndex'] ?? 0),
                'visible'   => (int) ($cProps['Visible'] ?? 1),
                'enabled'   => (int) ($cProps['Enabled'] ?? 1),
                'value'     => $liveOverrides[$cName] ?? ($cProps['Text'] ?? ($cProps['Caption'] ?? '')),
            ];
        }

        $menuState = [];
        foreach ($frxJsonDoc['menus'] as $menu) {
            $this->collectMenuCookie($menu, $procTable, $menuState);
        }

        $jsonHash = hash('sha256', (string) json_encode($frxJsonDoc));
        $codeHash = (string) hash_file('sha256', $codePhpPath);
        $stateSig = hash('sha256', $jsonHash . '|' . $codeHash);

        $cookie = [
            'cookie_header' => [
                'format'       => self::COOKIE_FORMAT,
                'form_name'    => (string) $winNode['name'],
                'generated_at' => gmdate('c'),
                'signature'    => $stateSig,
                'json_sha256'  => $jsonHash,
                'code_sha256'  => $codeHash,
            ],
            'runtime_env' => [
                'bridge_dll' => (string) $attrs['CVB_Win32Bridge'],
                'menu_dll'   => (string) $attrs['CVB_MenuEngine'],
                'zero_ffi'   => (int) $attrs['CVB_ZeroFFI'],
                'dark_mode'  => (int) ($winProps['DarkMode'] ?? 1),
                'dpi_mode'   => $dpiMode,
            ],
            'calculated_geometry' => [
                'left'          => $left,
                'top'           => $top,
                'client_width'  => $clientW,
                'client_height' => $clientH,
                'outer_width'   => $outerW,
                'outer_height'  => $outerH,
            ],
            'frx_offsets'   => $frxJsonDoc['frx_binary']['resources'],
            'proc_dispatch' => $procTable,
            'controls'      => $controlState,
            'menus'         => $menuState,
        ];

        $encoded = (string) json_encode($cookie, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents($cvbfOutPath, str_replace("\n", "\r\n", $encoded) . "\r\n", LOCK_EX);

        return $cookie;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function loadIfValid(string $cvbfPath, string $frxJsonPath, string $codePhpPath): ?array
    {
        $cookie      = json_decode((string) file_get_contents($cvbfPath), true);
        $doc         = json_decode((string) file_get_contents($frxJsonPath), true);
        $jsonHash    = hash('sha256', (string) json_encode($doc));
        $codeHash    = (string) hash_file('sha256', $codePhpPath);
        $expectedSig = hash('sha256', $jsonHash . '|' . $codeHash);
        $storedSig   = (string) ($cookie['cookie_header']['signature'] ?? '');

        if ($storedSig === '' || !hash_equals($expectedSig, $storedSig)) {
            return null;
        }

        return $cookie;
    }

    /**
     * @param array<string, mixed> $menuNode
     * @param array<string, array<string, string>> $procTable
     * @param array<int, array<string, mixed>> $menuOut
     */
    private function collectMenuCookie(array $menuNode, array &$procTable, array &$menuOut): void
    {
        $mName = (string) $menuNode['name'];
        $mProc = $menuNode['proc'] ?? [];
        $pId   = (int) ($mProc['proc_id'] ?? 0);

        if ($pId > 0 && empty($menuNode['separator'])) {
            $procTable[(string) $pId] = [
                'target' => $mName,
                'symbol' => (string) $mProc['proc_symbol'],
                'router' => (string) $mProc['php_dispatch'],
            ];
        }

        $menuOut[] = [
            'name'      => $mName,
            'caption'   => (string) $menuNode['caption'],
            'index'     => (int) $menuNode['index'],
            'proc_id'   => $pId,
            'separator' => !empty($menuNode['separator']),
        ];

        foreach ($menuNode['items'] as $sub) {
            $this->collectMenuCookie($sub, $procTable, $menuOut);
        }
    }
}