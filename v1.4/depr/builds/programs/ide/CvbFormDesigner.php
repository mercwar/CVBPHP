<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Visual Form Designer & Property Inspector (Built on AvisWinCtrl)
 * Location: programs\ide\CvbFormDesigner.php
 */
final class CvbFormDesigner
{
    /** @var array<string, mixed> */
    public array $formSpec = array(
        'name'    => 'Form1',
        'caption' => 'CVBPHP Form1',
        'width'   => 780,
        'height'  => 540,
    );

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
    public array $controls = array();

    private int $nextId        = 2001;
    private int $selectedIndex = -1;

    /**
     * @return array<string, mixed>
     */
    public function addControl(int $hwndCanvas, string $vbType, string $caption = ''): array
    {
        $clip = 0x04000000; // WS_CLIPSIBLINGS

        $catalog = array(
            'CommandButton' => array('win32' => 'BUTTON',   'prefix' => 'cmd', 'w' => 120, 'h' => 28,  'style' => $clip),
            'TextBox'       => array('win32' => 'EDIT',     'prefix' => 'txt', 'w' => 180, 'h' => 24,  'style' => 0x0080 | 0x00800000 | $clip),
            'Label'         => array('win32' => 'STATIC',   'prefix' => 'lbl', 'w' => 140, 'h' => 20,  'style' => $clip),
            'ListBox'       => array('win32' => 'LISTBOX',  'prefix' => 'lst', 'w' => 180, 'h' => 110, 'style' => 0x00200001 | 0x00800000 | $clip),
            'ComboBox'      => array('win32' => 'COMBOBOX', 'prefix' => 'cbo', 'w' => 180, 'h' => 140, 'style' => 0x00200003 | $clip),
            'CheckBox'      => array('win32' => 'BUTTON',   'prefix' => 'chk', 'w' => 140, 'h' => 22,  'style' => 0x0003 | $clip),
            'ProgressBar'   => array('win32' => 'PROGRESS', 'prefix' => 'prg', 'w' => 180, 'h' => 22,  'style' => $clip),
        );

        $spec  = $catalog[$vbType] ?? $catalog['CommandButton'];
        $index = count($this->controls) + 1;
        $id    = $this->nextId++;
        $name  = $spec['prefix'] . ucfirst(strtolower(str_replace('Button', '', $vbType))) . $index;
        $cap   = $caption !== '' ? $caption : ($vbType . $index);

        $x = 16 + (($index - 1) % 3) * 195;
        $y = 16 + (int) floor(($index - 1) / 3) * 40;
        if (!empty($this->controls)) {
            $prev  = $this->controls[count($this->controls) - 1];
            $nextY = (int) $prev['y'] + ($prev['win32Type'] === 'COMBOBOX' ? 32 : (int) $prev['h']) + 10;
            if ($nextY + (int) $spec['h'] <= ((int) $this->formSpec['height'] - 48)) {
                $x = (int) $prev['x'];
                $y = $nextY;
            } else {
                $x = (int) $prev['x'] + 200;
                $y = 16;
            }
        }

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
                AvisWinCtrl::setBounds($hwnd, $x, $y, $spec['w'], $spec['h']);
                AvisTracker::bind('DESIGN_CTRL_' . $name, $hwnd);
            }
        }

        $record = array(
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
        );

        $this->controls[]    = $record;
        $this->selectedIndex = count($this->controls) - 1;
        return $record;
    }

    public function syncAllBounds(): void
    {
        foreach ($this->controls as $ctrl) {
            if (($ctrl['hwnd'] ?? 0) !== 0) {
                AvisWinCtrl::setBounds(
                    (int) $ctrl['hwnd'],
                    (int) $ctrl['x'],
                    (int) $ctrl['y'],
                    (int) $ctrl['w'],
                    (int) $ctrl['h']
                );
            }
        }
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
        $this->controls      = array();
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

    private function sanitizeClassBody(string $rawCode): string
    {
        $code = trim($rawCode);
        if ($code === '') {
            return '';
        }

        $code = (string) preg_replace('/^\s*<\?php\b|\?>\s*$/i', '', $code);
        $code = trim($code);

        if (preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+[A-Za-z0-9_]+(?:\s+extends\s+[A-Za-z0-9_\\\\]+)?(?:\s+implements\s+[A-Za-z0-9_\\\\,\s]+)?\s*\{/i', $code, $m, PREG_OFFSET_CAPTURE)) {
            $openPos  = (int) $m[0][1] + strlen($m[0][0]) - 1;
            $depth    = 0;
            $len      = strlen($code);
            $closePos = -1;

            for ($i = $openPos; $i < $len; $i++) {
                if ($code[$i] === '{') {
                    $depth++;
                } elseif ($code[$i] === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $closePos = $i;
                        break;
                    }
                }
            }

            if ($closePos > $openPos) {
                $inner = substr($code, $openPos + 1, $closePos - $openPos - 1);
                $after = trim(substr($code, $closePos + 1));
                $code  = trim($inner . ($after !== '' ? "\r\n\r\n" . $after : ''));
            }
        }

        $balance   = 0;
        $safeLines = array();
        $lines     = preg_split('/\r\n|\r|\n/', $code);
        if (!is_array($lines)) {
            $lines = array();
        }
        foreach ($lines as $line) {
            $opens  = substr_count($line, '{');
            $closes = substr_count($line, '}');
            if ($balance + $opens - $closes < 0) {
                continue;
            }
            $balance += ($opens - $closes);
            $safeLines[] = $line;
        }
        while ($balance > 0) {
            $safeLines[] = '}';
            $balance--;
        }

        return trim(implode("\r\n", $safeLines));
    }

    public function compileAvis(string $outAvisPath, string $userCode): void
    {
        $title  = addslashes((string) $this->formSpec['caption']);
        $width  = (string) (int) $this->formSpec['width'];
        $height = (string) (int) $this->formSpec['height'];

        $initLines  = array();
        $eventCases = array();

        $initTpl = <<<'PHP'
        $this->controls['__NAME__'] = AvisWinCtrl::createControl($this->hwndForm, '__TYPE__', __ID__, '__CAP__', __X__, __Y__, __W__, __H__, __STYLE__);
        AvisWinCtrl::setBounds($this->controls['__NAME__'], __X__, __Y__, __W__, __H__);
PHP;

        $caseTpl = <<<'PHP'
                case __ID__:
                    if (method_exists($this, '__HANDLER__')) { $this->__HANDLER__(); }
                    break;
PHP;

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

            $initLines[] = strtr($initTpl, array(
                '__NAME__'  => $name,
                '__TYPE__'  => $type,
                '__ID__'    => (string) $id,
                '__CAP__'   => $cap,
                '__X__'     => (string) $x,
                '__Y__'     => (string) $y,
                '__W__'     => (string) $w,
                '__H__'     => (string) $h,
                '__STYLE__' => (string) $style,
            ));

            $handler = ($type === 'BUTTON') ? ($name . '_Click') : ($name . '_Change');
            $eventCases[] = strtr($caseTpl, array(
                '__ID__'      => (string) $id,
                '__HANDLER__' => $handler,
            ));
        }

        $cleanCode  = $this->sanitizeClassBody($userCode);
        $initBlock  = implode("\n", $initLines);
        $casesBlock = implode("\n", $eventCases);
        $codeLines  = preg_split('/\r\n|\r|\n/', $cleanCode);
        if (!is_array($codeLines)) {
            $codeLines = array();
        }
        $indented = implode("\n", array_map(
            static fn(string $line): string => '    ' . $line,
            $codeLines
        ));

        $rootLiteral = addslashes(dirname(__DIR__, 2));

        $template = <<<'PHP'
<?php
declare(strict_types=1);
set_time_limit(0);

$rootDir = '__ROOT_DIR__';
require_once $rootDir . '\programs\mods\AvisMods.php';

AvisWinCtrl::init();
AvisTracker::init();

final class CvbAppForm1
{
    public int $hwndForm = 0;

    /** @var array<string, int> */
    public array $controls = array();

    public function run(): void
    {
        $this->hwndForm = AvisWinCtrl::createWindow('__TITLE__', 140, 100, __WIDTH__, __HEIGHT__);
        if ($this->hwndForm === 0) {
            return;
        }
        $icoPath = $rootDir . '\programs\assets\cvbphp.ico';
        AvisIcon::applyToWindow($this->hwndForm, $icoPath);

__INIT_BLOCK__

        if (method_exists($this, 'Form_Load')) {
            $this->Form_Load();
        }

        AvisWinCtrl::show($this->hwndForm, 5);

        while ((int) AvisWin32::IsWindow($this->hwndForm) !== 0) {
            if (AvisWinCtrl::pumpMessages(0, 64) < 0) {
                break;
            }
            while (($cmd = AvisWinCtrl::popCommand($this->hwndForm)) !== null) {
                switch ($cmd['ctrlId']) {
__CASES_BLOCK__
                }
            }
            AvisWin32::Sleep(10);
        }
    }

__USER_METHODS__
}

$app = new CvbAppForm1();
$app->run();
PHP;

        $script = strtr($template, array(
            '__ROOT_DIR__'     => $rootLiteral,
            '__TITLE__'        => $title,
            '__WIDTH__'        => $width,
            '__HEIGHT__'       => $height,
            '__INIT_BLOCK__'   => $initBlock,
            '__CASES_BLOCK__'  => $casesBlock,
            '__USER_METHODS__' => $indented,
        ));

        AvisFio::writeText($outAvisPath, $script . "\r\n");
    }
}

