<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Visual Form Designer & Property Inspector (Built on AvisWinCtrl)
 * Location: programs\ide\CvbFormDesigner.php
 */
final class CvbFormDesigner
{
    /** @var array<string, mixed> */
    public array $formSpec = [
        'name'    => 'Form1',
        'caption' => 'CVBPHP Form1',
        'width'   => 780,
        'height'  => 540,
    ];

    /**
     * @var array<int, array{
     *   id: int,
     *   name: string,
     *   win32Type: string,
     *   vbType: string,
     *   caption: string,
     *   x: int,
     *   y: int,
     *   w: int,
     *   h: int,
     *   style: int,
     *   hwnd: int
     * }>
     */
    public array $controls = [];

    private int $nextId        = 2001;
    private int $selectedIndex = -1;

    /**
     * @return array<string, mixed>
     */
    public function addControl(int $hwndCanvas, string $vbType, string $caption = ''): array
    {
        $catalog = [
            'CommandButton' => ['win32' => 'BUTTON',   'prefix' => 'cmd', 'w' => 135, 'h' => 32,  'style' => 0],
            'TextBox'       => ['win32' => 'EDIT',     'prefix' => 'txt', 'w' => 210, 'h' => 26,  'style' => 0x0080],
            'Label'         => ['win32' => 'STATIC',   'prefix' => 'lbl', 'w' => 140, 'h' => 22,  'style' => 0],
            'ListBox'       => ['win32' => 'LISTBOX',  'prefix' => 'lst', 'w' => 220, 'h' => 150, 'style' => 0x00200001],
            'ComboBox'      => ['win32' => 'COMBOBOX', 'prefix' => 'cbo', 'w' => 190, 'h' => 160, 'style' => 0x00200003],
            'CheckBox'      => ['win32' => 'BUTTON',   'prefix' => 'chk', 'w' => 150, 'h' => 24,  'style' => 0x0003],
            'ProgressBar'   => ['win32' => 'PROGRESS', 'prefix' => 'prg', 'w' => 220, 'h' => 24,  'style' => 0],
        ];

        $spec  = $catalog[$vbType] ?? $catalog['CommandButton'];
        $index = count($this->controls) + 1;
        $id    = $this->nextId++;
        $name  = $spec['prefix'] . ucfirst(strtolower(str_replace('Button', '', $vbType))) . $index;
        $cap   = $caption !== '' ? $caption : ($vbType . $index);

        $x = 24 + (($index - 1) % 3) * 145;
        $y = 24 + (int) floor(($index - 1) / 3) * 48;

        $hwnd = 0;
        if ($hwndCanvas !== 0) {
            $hwnd = AvisWinCtrl::createControl(
                $hwndCanvas,
                $spec['win32'],
                $id,
                $cap,
                $x,
                $y,
                $spec['w'],
                $spec['h'],
                $spec['style']
            );
            if ($hwnd !== 0) {
                AvisTracker::bind('DESIGN_CTRL_' . $name, $hwnd);
            }
        }

        $record = [
            'id'        => $id,
            'name'      => $name,
            'win32Type' => $spec['win32'],
            'vbType'    => $vbType,
            'caption'   => $cap,
            'x'         => $x,
            'y'         => $y,
            'w'         => $spec['w'],
            'h'         => $spec['h'],
            'style'     => $spec['style'],
            'hwnd'      => $hwnd,
        ];

        $this->controls[]    = $record;
        $this->selectedIndex = count($this->controls) - 1;
        return $record;
    }

    public function selectIndex(int $idx): void
    {
        if ($idx >= 0 && $idx < count($this->controls)) {
            $this->selectedIndex = $idx;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getSelected(): ?array
    {
        return $this->controls[$this->selectedIndex] ?? null;
    }

    public function updateProperty(string $prop, string $value): void
    {
        if (!isset($this->controls[$this->selectedIndex])) {
            return;
        }

        $ctrl = &$this->controls[$this->selectedIndex];
        switch ($prop) {
            case 'Name':
                $ctrl['name'] = preg_replace('/[^A-Za-z0-9_]/', '', $value) ?: $ctrl['name'];
                break;
            case 'Caption':
                $ctrl['caption'] = $value;
                if ($ctrl['hwnd'] !== 0) {
                    AvisWinCtrl::setText((int) $ctrl['hwnd'], $value);
                }
                break;
            case 'Left':
                $ctrl['x'] = (int) $value;
                break;
            case 'Top':
                $ctrl['y'] = (int) $value;
                break;
            case 'Width':
                $ctrl['w'] = max(20, (int) $value);
                break;
            case 'Height':
                $ctrl['h'] = max(18, (int) $value);
                break;
        }

        if ($ctrl['hwnd'] !== 0) {
            AvisWinCtrl::setBounds((int) $ctrl['hwnd'], (int) $ctrl['x'], (int) $ctrl['y'], (int) $ctrl['w'], (int) $ctrl['h']);
        }
        unset($ctrl);
    }

    public function clearAll(): void
    {
        foreach ($this->controls as $ctrl) {
            if (($ctrl['hwnd'] ?? 0) !== 0) {
                AvisWinCtrl::destroy((int) $ctrl['hwnd']);
            }
        }
        $this->controls      = [];
        $this->selectedIndex = -1;
    }

    public function setVisible(bool $visible): void
    {
        $cmd = $visible ? 5 : 0;
        foreach ($this->controls as $ctrl) {
            if (($ctrl['hwnd'] ?? 0) !== 0) {
                AvisWinCtrl::show((int) $ctrl['hwnd'], $cmd);
            }
        }
    }

    public function compileAvis(string $outAvisPath, string $userCode): void
    {
        $title  = addslashes((string) $this->formSpec['caption']);
        $width  = (int) $this->formSpec['width'];
        $height = (int) $this->formSpec['height'];

        $initLines  = [];
        $eventCases = [];

        foreach ($this->controls as $ctrl) {
            $name  = (string) $ctrl['name'];
            $type  = (string) $ctrl['win32Type'];
            $id    = (int) $ctrl['id'];
            $cap   = addslashes((string) $ctrl['caption']);
            $x     = (int) $ctrl['x'];
            $y     = (int) $ctrl['y'];
            $w     = (int) $ctrl['w'];
            $h     = (int) $ctrl['h'];
            $style = (int) $ctrl['style'];

            $initLines[] = sprintf(
                "        \$this->controls['%s'] = AvisWinCtrl::createControl(\$this->hwndForm, '%s', %d, '%s', %d, %d, %d, %d, %d);",
                $name,
                $type,
                $id,
                $cap,
                $x,
                $y,
                $w,
                $h,
                $style
            );

            $handler = ($type === 'BUTTON') ? ($name . '_Click') : ($name . '_Change');
            $eventCases[] = sprintf(
                "                case %d:\n                    if (method_exists(\$this, '%s')) { \$this->%s(); }\n                    break;",
                $id,
                $handler,
                $handler
            );
        }

        $initBlock  = implode("\n", $initLines);
        $casesBlock = implode("\n", $eventCases);
        $indented   = implode("\n", array_map(
            static fn(string $line): string => '    ' . $line,
            preg_split('/\r\n|\r|\n/', trim($userCode)) ?: []
        ));

        $script = <<<PHP
<?php
declare(strict_types=1);
set_time_limit(0);

\$rootDir = dirname(__DIR__, 2);
require_once \$rootDir . '\\programs\\mods\\AvisMods.php';

AvisWinCtrl::init();
AvisTracker::init();

final class CvbAppForm1
{
    public int \$hwndForm = 0;

    /** @var array<string, int> */
    public array \$controls = [];

    public function run(): void
    {
        \$this->hwndForm = AvisWinCtrl::createWindow('{$title}', 140, 100, {$width}, {$height});
        if (\$this->hwndForm === 0) {
            return;
        }
        \$icoPath = \$rootDir . '\\programs\\assets\\cvbphp.ico';
        AvisIcon::applyToWindow(\$this->hwndForm, \$icoPath);

{$initBlock}

        if (method_exists(\$this, 'Form_Load')) {
            \$this->Form_Load();
        }

        AvisWinCtrl::show(\$this->hwndForm, 5);

        while ((int) AvisWin32::IsWindow(\$this->hwndForm) !== 0) {
            if (AvisWinCtrl::pumpMessages(0, 64) < 0) {
                break;
            }
            while ((\$cmd = AvisWinCtrl::popCommand(\$this->hwndForm)) !== null) {
                switch (\$cmd['ctrlId']) {
{$casesBlock}
                }
            }
            AvisWin32::Sleep(10);
        }
    }

{$indented}
}

\$app = new CvbAppForm1();
\$app->run();
PHP;

        AvisFio::writeText($outAvisPath, $script . "\r\n");
    }
}
