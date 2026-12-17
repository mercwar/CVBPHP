<?php
class AvisDesignerIO {
    private AvisDesignerState $st;
    private AvisDesignerCanvas $canvas;

    public function __construct(AvisDesignerState $st, AvisDesignerCanvas $canvas) {
        $this->st     = $st;
        $this->canvas = $canvas;
    }

    public function collectControlsSpec(): array {
        $out = array();
        foreach ($this->st->controlIds as $cid) {
            $rec = $this->st->getRecord($cid);
            if (!$rec) continue;

            $item = array(
                'id'     => (int)$rec['id'],
                'name'   => preg_replace('/[^A-Za-z0-9_]/', '_', (string)$rec['name']),
                'class'  => (string)$rec['class'],
                'text'   => (string)$rec['text'],
                'style'  => array((int)$rec['style']),
                'x'      => (int)($rec['x'] - $this->st->canvasX),
                'y'      => (int)($rec['y'] - $this->st->canvasY),
                'width'  => (int)$rec['w'],
                'height' => (int)$rec['h'],
            );
            if (!empty($rec['exStyle'])) {
                $item['exStyle'] = $rec['exStyle'];
            }
            $out[] = $item;
        }
        return $out;
    }

    public function getControlEventNames(array $ctrl): array {
        $cls   = strtoupper((string)($ctrl['class'] ?? ''));
        $style = is_array($ctrl['style'] ?? null) ? (int)($ctrl['style'][0] ?? 0) : (int)($ctrl['style'] ?? 0);
        $base  = ($cls === 'STATIC' || $cls === 'MSCTLS_PROGRESS32')
            ? array('Click', 'DblClick', 'MouseDown', 'MouseUp')
            : array('Click', 'DblClick', 'GotFocus', 'LostFocus', 'MouseDown', 'MouseUp', 'KeyDown');

        $extra = array();
        if ($cls === 'BUTTON' && (($style & 0x000F) === 0x0003)) {
            $extra = array('Change');
        } elseif ($cls === 'EDIT' || $cls === 'MSCTLS_PROGRESS32') {
            $extra = array('Change');
        } elseif ($cls === 'COMBOBOX') {
            $extra = array('Change', 'DropDown');
        } elseif ($cls === 'LISTBOX') {
            $extra = array('Change', 'Scroll');
        }

        return array_values(array_unique(array_merge($base, $extra)));
    }

    public function resolveStyleInt(mixed $rawStyle): int {
        if (is_int($rawStyle)) return $rawStyle;
        if (is_numeric($rawStyle)) return intval((string)$rawStyle, 0);
        if (!is_array($rawStyle)) return 0x50000000;

        $bits = 0;
        foreach ($rawStyle as $item) {
            if (is_int($item)) {
                $bits |= $item;
            } elseif (is_numeric($item)) {
                $bits |= intval((string)$item, 0);
            } elseif (is_string($item)) {
                $bits |= $this->st->win->resolveConst(strtoupper(trim($item)), 0);
            }
        }
        return ($bits !== 0) ? $bits : 0x50000000;
    }

    public function loadDesign(): void {
        $dir = rtrim($this->st->projectDir, '\\/');
        if ($dir === '') return;

        $sep        = DIRECTORY_SEPARATOR;
        $targetJson = $this->st->formName . '.json';
        $rcPath     = $dir . $sep . $this->st->formName . '.rc';
        if (file_exists($rcPath) && preg_match('/^\s*\d+\s+RCDATA\s+"([^"]+)"/mi', $this->readFile($rcPath), $m)) {
            $targetJson = str_replace(array('\\\\', '/'), $sep, trim($m[1]));
        }

        $targetPath = preg_match('/^[a-zA-Z]:\\\\/', $targetJson) ? $targetJson : ($dir . $sep . $targetJson);
        if (!file_exists($targetPath)) {
            $this->st->setStatus("New project ready ({$targetJson}) - Click controls from Toolbox");
            return;
        }

        $raw  = trim(preg_replace('/^\xEF\xBB\xBF/', '', $this->readFile($targetPath)), "\0 \t\r\n");
        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data) || !is_array($data['controls'] ?? null)) {
            $this->st->setStatus('JSON error in ' . basename($targetPath) . ': ' . json_last_error_msg());
            return;
        }

        $this->canvas->clearAll();
        $this->st->nextCtrlId = 1001;

        $loaded = 0;
        foreach ($data['controls'] as $c) {
            if (!is_array($c)) continue;
            $savedName = trim((string)($c['name'] ?? ''));
            $savedId   = (int)($c['id'] ?? 0);

            $newId = $this->canvas->spawnControl(
                (string)($c['class'] ?? 'BUTTON'),
                (string)($c['text'] ?? ''),
                $this->st->canvasX + (int)($c['x'] ?? 20),
                $this->st->canvasY + (int)($c['y'] ?? 20),
                (int)($c['width'] ?? ($c['w'] ?? 100)),
                (int)($c['height'] ?? ($c['h'] ?? 26)),
                $this->resolveStyleInt($c['style'] ?? 0x50000000),
                $savedName !== '' ? $savedName : null,
                $savedId > 0 ? $savedId : null
            );
            if ($newId > 0) {
                if (!empty($c['exStyle'])) {
                    $rec = $this->st->getRecord($newId);
                    if (is_array($rec)) {
                        $rec['exStyle'] = $c['exStyle'];
                        $this->st->putRecord($newId, $rec);
                    }
                }
                $loaded++;
            }
        }

        $this->st->setStatus("Loaded {$loaded} control(s) from " . basename($targetPath));
    }

    public function saveDesign(): void {
        $dir = rtrim($this->st->projectDir, '\\/');
        if ($dir === '') return;
        if (!is_dir($dir)) mkdir($dir, 0777, true);

        $sep        = DIRECTORY_SEPARATOR;
        $targetJson = $dir . $sep . $this->st->formName . '.json';
        if (empty($this->st->controlIds) && file_exists($targetJson)) {
            $confirm = (int)$this->st->win->ffi->CbordExec(
                'MessageBoxA(' . $this->st->win->hwnd . ', "Canvas is empty. Overwrite ' . addslashes($this->st->formName) . '.json with 0 controls?", "Confirm Empty Save", 36)'
            );
            if ($confirm !== 6) {
                $this->st->setStatus('Save cancelled.');
                return;
            }
        }

        $this->exportRunnableApp(null, true);
    }

    public function exportRunnableApp(?string $overrideCode = null, bool $allowEmptyOverwrite = false): void {
        $sep          = DIRECTORY_SEPARATOR;
        $controlsOut  = $this->collectControlsSpec();
        $codeFileName = $this->st->formName . '.code.php';
        $jsonOutPath  = $this->st->projectDir . $sep . $this->st->formName . '.json';
        $rcOutPath    = $this->st->projectDir . $sep . $this->st->formName . '.rc';
        $avisOutPath  = $this->st->projectDir . $sep . $this->st->formName . '.avis';
        $codeOutPath  = $this->st->projectDir . $sep . $codeFileName;

        $existingSpec = array();
        if (file_exists($jsonOutPath)) {
            $prevRaw = trim(preg_replace('/^\xEF\xBB\xBF/', '', $this->readFile($jsonOutPath)), "\0 \t\r\n");
            $decoded = json_decode($prevRaw, true);
            if (is_array($decoded)) $existingSpec = $decoded;
        }

        if (!$allowEmptyOverwrite && empty($controlsOut) && !empty($existingSpec['controls'])) {
            $controlsOut = $existingSpec['controls'];
        }

        $eventsMap = array(
            'Form_Load'    => 'Form_Load',
            'Form_Resize'  => 'Form_Resize',
            'Form_Paint'   => 'Form_Paint',
            'Form_KeyDown' => 'Form_KeyDown',
            'Form_Tick'    => 'Form_Tick',
            'Form_Unload'  => 'Form_Unload',
        );
        foreach ($controlsOut as $ctrl) {
            $name = preg_replace('/[^A-Za-z0-9_]/', '_', (string)($ctrl['name'] ?? ''));
            if ($name === '') continue;
            foreach ($this->getControlEventNames($ctrl) as $ev) {
                $eventsMap["{$name}_{$ev}"] = "{$name}_{$ev}";
            }
        }

        $cleanSpec = array(
            'dll'        => 'cbord.dll',
            'theme'      => (string)($existingSpec['theme'] ?? 'fire_gem_gold'),
            'preload'    => array('avis_root.dll', 'avis_tracker.dll', 'avis_fio.dll', 'avis_reg.dll', 'avis_box.dll', 'avis_json.dll', 'avis_rich.dll', 'avis_tree.dll', 'comctl32.dll'),
            'codeBehind' => $codeFileName,
            'events'     => $eventsMap,
            'class'      => is_array($existingSpec['class'] ?? null) ? $existingSpec['class'] : array(
                'name'       => 'AVIS_DESIGNED_' . strtoupper($this->st->formName),
                'style'      => array('CS_HREDRAW', 'CS_VREDRAW'),
                'wndProc'    => array('module' => 'user32.dll', 'symbol' => 'DefWindowProcA'),
                'cursor'     => 'IDC_ARROW',
                'background' => 'COLOR_WINDOW',
            ),
            'window'     => is_array($existingSpec['window'] ?? null) ? $existingSpec['window'] : array(
                'title'  => $this->st->formName,
                'style'  => array('WS_VISIBLE', 'WS_OVERLAPPEDWINDOW'),
                'x'      => 240,
                'y'      => 180,
                'width'  => $this->st->canvasW + 20,
                'height' => $this->st->canvasH + 42,
                'show'   => 'SW_SHOW',
            ),
            'controls'   => $controlsOut,
            'procs'      => is_array($existingSpec['procs'] ?? null) ? $existingSpec['procs'] : array('onInit' => array(), 'onLoop' => array(), 'onCleanup' => array()),
            'loop'       => is_array($existingSpec['loop'] ?? null) ? $existingSpec['loop'] : array('peekFlag' => 'PM_REMOVE', 'sleepMs' => 15),
        );

        $jsonEncoded = json_encode($cleanSpec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($jsonEncoded === false) {
            $this->st->setStatus('JSON encode failed: ' . json_last_error_msg());
            return;
        }

        $this->writeFile($jsonOutPath, $jsonEncoded . "\r\n");
        $this->writeFile($rcOutPath, '101 RCDATA "' . $this->st->formName . '.json"' . "\r\n");

$dirConst = chr(95) . chr(95) . 'DIR' . chr(95) . chr(95);
$sq       = chr(39);
$bs       = chr(92);
$avisText = chr(60) . "?php\r\n"
. 'foreach (glob(' . $dirConst . ' . ' . $sq . $bs . 'mods' . $bs . '*.php' . $sq . ') ?: array() as $__mod) {' . "\r\n"
. '    require_once $__mod;' . "\r\n"
. '}' . "\r\n"
. '$runner = realpath(' . $dirConst . ' . ' . $sq . $bs . '..' . $bs . '..' . $bs . '..' . $bs . 'common' . $bs . 'runner.php' . $sq . ');' . "\r\n"
. '$rcFile = ' . $dirConst . ' . ' . $sq . $bs . $this->st->formName . '.rc' . $sq . ';' . "\r\n"
. '$argv = array($runner, $rcFile);' . "\r\n"
. '$argc = 2;' . "\r\n"
. 'require $runner;' . "\r\n";
$this->writeFile($avisOutPath, $avisText);
$codeToWrite = $overrideCode ?? $this->buildCodeBehindStubs($this->readFile($codeOutPath), $controlsOut);
$this->writeFile($codeOutPath, $codeToWrite);
$this->st->setStatus("Saved & Built {$this->st->formName}.avis (" . count($controlsOut) . " controls)");
}
public function buildCodeBehindStubs(string $existingCode, array $controlsOut): string {
$phpTag   = chr(60) . '?php';
$dirConst = chr(95) . chr(95) . 'DIR' . chr(95) . chr(95);
$sq       = chr(39);
$bs       = chr(92);
$sig      = '(AvisFormContext $DLL): void';
$out      = rtrim($existingCode);
if ($out === '') {
$out  = $phpTag . "\r\n";
$out .= 'foreach (glob(' . $dirConst . ' . ' . $sq . $bs . 'mods' . $bs . '*.php' . $sq . ') ?: array() as $__mod) { require_once $__mod; }' . "\r\n\r\n";
$out .= "function Form_Load{$sig} {\r\n}\r\n\r\n";
$out .= "function Form_Resize{$sig} {\r\n}\r\n\r\n";
$out .= "function Form_Paint{$sig} {\r\n}\r\n\r\n";
$out .= "function Form_KeyDown{$sig} {\r\n}\r\n\r\n";
$out .= "function Form_Tick{$sig} {\r\n}\r\n\r\n";
$out .= "function Form_Unload{$sig} {\r\n}\r\n";
} else {
foreach (array('Form_Load', 'Form_Resize', 'Form_Paint', 'Form_KeyDown', 'Form_Tick', 'Form_Unload') as $ev) {
if (preg_match('/\bfunction\s+' . preg_quote($ev, '/') . '\b/i', $out) !== 1) {
$out .= "\r\n\r\nfunction {$ev}{$sig} {\r\n}";
}
}
}
foreach ($controlsOut as $ctrl) {
$name = preg_replace('/[^A-Za-z0-9_]/', '_', (string)($ctrl['name'] ?? ''));
if ($name === '') continue;
foreach ($this->getControlEventNames($ctrl) as $ev) {
$fn = "{$name}_{$ev}";
if (preg_match('/\bfunction\s+' . preg_quote($fn, '/') . '\b/i', $out) !== 1) {
$out .= "\r\n\r\nfunction {$fn}{$sig} {\r\n}";
}
}
}
return rtrim($out) . "\r\n";
}
public function createMod(string $customName = ''): string {
$sep     = DIRECTORY_SEPARATOR;
$modsDir = rtrim($this->st->projectDir, '\/') . $sep . 'mods';
if (!is_dir($modsDir)) @mkdir($modsDir, 0777, true);
if ($this->st->rootFfi !== null) $this->st->rootFfi->AvisRoot_EnsureDirW($this->st->toWide($modsDir));
$baseName = preg_replace('/[^A-Za-z0-9_]/', '', trim($customName));
if ($baseName === '') {
$idx = 1;
while (file_exists($modsDir . $sep . "mod{$idx}.php")) $idx++;
$baseName = "mod_{$idx}";
}
$modPath   = $modsDir . $sep . "{$baseName}.php";
$className = str_replace(' ', '', ucwords(str_replace('_', ' ', $baseName)));
if ($this->readFile($modPath) === '') {
$sig  = '(AvisFormContext $DLL): void';
$stub = chr(60) . "?php\r\n// Module Class: mods" . chr(92) . "{$baseName}.php\r\n\r\nclass {$className} {\r\n    public static function init{$sig} {\r\n    }\r\n}\r\n";
$this->writeFile($modPath, $stub);
}
$this->st->setStatus("Created class {$className} in mods" . chr(92) . "{$baseName}.php");
return $modPath;
}
public function readFile(string $path): string {
if ($this->st->fioFfi !== null) {
$wPath = $this->st->toWide($path);
if ($this->st->fioFfi->AvisFio_FileExistsW($wPath) != 0) {
$outLen = $this->st->fioFfi->new('uint32_t');
$ptr    = $this->st->fioFfi->AvisFio_ReadAllUtf8W($wPath, FFI::addr($outLen));
if ($ptr !== null) {
$str = FFI::string($ptr, (int)$outLen->cdata);
$this->st->fioFfi->AvisFio_FreeBuffer($ptr);
if ($str !== '') {
return $str;
}
}
}
}
return file_exists($path) ? (file_get_contents($path) ?: '') : '';
}
public function writeFile(string $path, string $content): void {
if ($this->st->fioFfi !== null) {
$ok = (int)$this->st->fioFfi->AvisFio_WriteAllUtf8W($this->st->toWide($path), $content, strlen($content));
if ($ok !== 0) {
return;
}
}
file_put_contents($path, $content);
}
}