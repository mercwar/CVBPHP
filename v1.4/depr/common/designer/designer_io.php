<?php
class AvisDesignerIO {
    private AvisDesignerState $st;
    private AvisDesignerCanvas $canvas;

    public function __construct(AvisDesignerState $st, AvisDesignerCanvas $canvas) {
        $this->st     = $st;
        $this->canvas = $canvas;
    }

    public function collectControlsSpec(): array {
        $controlsOut = [];
        foreach ($this->st->controlIds as $cid) {
            $rec = $this->st->getRecord($cid);
            if (!$rec) continue;

            $name = preg_replace('/[^A-Za-z0-9_]/', '_', (string)$rec['name']);
            $controlsOut[] = [
                'id'     => $rec['id'],
                'name'   => $name,
                'class'  => $rec['class'],
                'text'   => $rec['text'],
                'style'  => [(int)$rec['style']],
                'x'      => $rec['x'] - $this->st->canvasX,
                'y'      => $rec['y'] - $this->st->canvasY,
                'width'  => $rec['w'],
                'height' => $rec['h'],
            ];
        }
        return $controlsOut;
    }

    public function getControlEventNames(array $ctrl): array {
        $cls   = strtoupper((string)($ctrl['class'] ?? ''));
        $style = is_array($ctrl['style'] ?? null)
            ? (int)($ctrl['style'][0] ?? 0)
            : (int)($ctrl['style'] ?? 0);

        if ($cls === 'STATIC' || $cls === 'MSCTLS_PROGRESS32') {
            $common = ['Click', 'DblClick', 'MouseDown', 'MouseUp'];
        } else {
            $common = ['Click', 'DblClick', 'GotFocus', 'LostFocus', 'MouseDown', 'MouseUp', 'KeyDown'];
        }

        $filtered = [];
        if ($cls === 'BUTTON' && (($style & 0x000F) === 0x0003)) {
            $filtered = ['Change'];
        } elseif ($cls === 'EDIT' || $cls === 'MSCTLS_PROGRESS32') {
            $filtered = ['Change'];
        } elseif ($cls === 'COMBOBOX') {
            $filtered = ['Change', 'DropDown'];
        } elseif ($cls === 'LISTBOX') {
            $filtered = ['Change', 'Scroll'];
        }

        return array_values(array_unique(array_merge($common, $filtered)));
    }
    public function saveDesign(): void {
        $dir = rtrim($this->st->projectDir, '\\/');
        if ($dir === '') {
            $this->st->setStatus('Error: Project directory is empty.');
            return;
        }

        if (empty($this->st->controlIds) && file_exists($dir . '\\' . $this->st->formName . '.json')) {
            $confirm = (int)$this->st->win->ffi->CbordExec(
                'MessageBoxA(' . $this->st->win->hwnd . ', "Canvas is empty. Overwrite ' . addslashes($this->st->formName) . '.json with 0 controls?", "Confirm Empty Save", 36)'
            );
            if ($confirm !== 6) {
                $this->st->setStatus('Save cancelled (kept existing controls).');
                return;
            }
        }

        $this->exportRunnableApp();
    }


    public function loadDesign(): void {
        $dir = rtrim($this->st->projectDir, '\\/');
        if ($dir === '') {
            $this->st->setStatus('Error: Project directory is empty.');
            return;
        }

        // 1. Resolve target JSON from <ProjectName>.rc (e.g. 101 RCDATA "test3.json")
        $targetJsonName = $this->st->formName . '.json';
        $rcPath         = $dir . '\\' . $this->st->formName . '.rc';
        if (file_exists($rcPath)) {
            $rcRaw = $this->readFile($rcPath);
            if ($rcRaw === '') {
                $rcRaw = (string)@file_get_contents($rcPath);
            }
            if (preg_match('/\b101\s+RCDATA\s+"([^"]+)"/i', $rcRaw, $m)) {
                $targetJsonName = trim($m[1]);
            }
        }

        $targetPath = $dir . '\\' . $targetJsonName;
        if (!file_exists($targetPath)) {
            $legacyDesign = $dir . '\\' . $this->st->formName . '.design.json';
            if (file_exists($legacyDesign)) {
                $targetPath = $legacyDesign;
            } else {
                $this->st->setStatus("No saved form found ({$targetJsonName})");
                return;
            }
        }

        $raw = $this->readFile($targetPath);
        if ($raw === '') {
            $raw = (string)@file_get_contents($targetPath);
        }
        $raw = trim(preg_replace('/^\xEF\xBB\xBF/', '', $raw), "\0 \t\r\n");

        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['controls']) || !is_array($data['controls'])) {
            $this->st->setStatus('Invalid or empty controls[] in ' . basename($targetPath));
            return;
        }

        // Clear existing canvas controls first
        foreach (array_reverse($this->st->controlIds) as $cid) {
            $this->st->selectedId = $cid;
            $this->canvas->deleteSelected();
        }
        $this->st->selectedId = 0;

        $loaded = 0;
        foreach ($data['controls'] as $c) {
            $cls   = (string)($c['class'] ?? 'BUTTON');
            $text  = (string)($c['text'] ?? '');
            $x     = $this->st->canvasX + (int)($c['x'] ?? 20);
            $y     = $this->st->canvasY + (int)($c['y'] ?? 20);
            $w     = (int)($c['width'] ?? 100);
            $h     = (int)($c['height'] ?? 26);
            $style = $this->resolveStyleInt($cls, $c['style'] ?? 0x50000000);

            $this->canvas->spawnControl($cls, $text, $x, $y, $w, $h, $style);

            $savedName = trim((string)($c['name'] ?? ''));
            if ($savedName !== '' && $this->st->selectedId > 0) {
                $rec = $this->st->getRecord($this->st->selectedId);
                if (is_array($rec)) {
                    $rec['name'] = $savedName;
                    if (method_exists($this->st, 'setRecord')) {
                        $this->st->setRecord($this->st->selectedId, $rec);
                    } elseif (method_exists($this->st, 'saveRecord')) {
                        $this->st->saveRecord($this->st->selectedId, $rec);
                    }
                    $this->st->setCtrlText('propName', $savedName);
                }
            }
            $loaded++;
        }

        $this->st->setStatus("Loaded {$loaded} control(s) via " . basename($rcPath) . " -> " . basename($targetPath));
    }


    private function resolveStyleInt(string $cls, mixed $rawStyle): int {
        if (is_int($rawStyle)) {
            return $rawStyle;
        }
        if (is_array($rawStyle)) {
            $map = array(
                'WS_CHILD'         => 0x40000000,
                'WS_VISIBLE'       => 0x10000000,
                'WS_BORDER'        => 0x00800000,
                'WS_VSCROLL'       => 0x00200000,
                'WS_TABSTOP'       => 0x00010000,
                'BS_PUSHBUTTON'    => 0x00000000,
                'BS_AUTOCHECKBOX'  => 0x00000003,
                'ES_AUTOHSCROLL'   => 0x00000080,
                'SS_NOTIFY'        => 0x00000100,
                'CBS_DROPDOWNLIST' => 0x00000003,
                'LBS_NOTIFY'       => 0x00000001,
            );
            $bits = 0;
            foreach ($rawStyle as $item) {
                if (is_int($item)) {
                    $bits |= $item;
                } elseif (is_string($item) && isset($map[strtoupper($item)])) {
                    $bits |= $map[strtoupper($item)];
                }
            }
            return ($bits !== 0) ? $bits : 0x50000000;
        }
        return 0x50000000;
    }


    public function createMod(string $customName = ''): string {
        $dir = rtrim($this->st->projectDir, '\\/');
        if ($dir === '') {
            $this->st->setStatus('Error: Project directory is empty.');
            return '';
        }

        $modsDir = $dir . '\\mods';
        if (!is_dir($modsDir)) {
            @mkdir($modsDir, 0777, true);
        }
        if ($this->st->rootFfi !== null) {
            $this->st->rootFfi->AvisRoot_EnsureDirW($this->st->toWide($modsDir));
        }

        $baseName = preg_replace('/[^A-Za-z0-9_]/', '_', trim($customName));
        if ($baseName === '') {
            $idx = 1;
            while ($this->readFile($modsDir . '\\mod_' . $idx . '.php') !== '') {
                $idx++;
            }
            $baseName = 'mod_' . $idx;
        }

        $modFile = $baseName . '.php';
        $modPath = $modsDir . '\\' . $modFile;
        $phpTag  = chr(60) . '?php';

        if ($this->readFile($modPath) === '') {
            $stub  = $phpTag . "\r\n"
                   . '// Module: mods\\' . $modFile . "\r\n"
                   . '// Project: ' . $this->st->formName . "\r\n\r\n"
                   . 'function ' . $baseName . '_Init(AvisFormContext $DLL): void {' . "\r\n"
                   . '    // Initialize module state or controls' . "\r\n"
                   . '}' . "\r\n";
            $this->writeFile($modPath, $stub);
        }

        $codeOutPath  = $dir . '\\' . $this->st->formName . '.code.php';
        $existingCode = $this->readFile($codeOutPath);
        if (trim($existingCode) === '') {
            $existingCode = $this->buildCodeBehindStubs('', $this->collectControlsSpec());
        } elseif (strpos($existingCode, '/mods/*.php') === false) {
            $loaderLine   = 'foreach (glob(__DIR__ . \'/mods/*.php\') ?: [] as $__mod) { require_once $__mod; }' . "\r\n\r\n";
            $existingCode = preg_replace('/^' . preg_quote($phpTag, '/') . '\s*/i', $phpTag . "\r\n" . $loaderLine, $existingCode, 1);
        }
        $this->writeFile($codeOutPath, $existingCode);

        $this->st->setStatus("Created PHP module via AvisFio -> mods\\{$modFile}");
        return $modPath;
    }

        public function buildCodeBehindStubs(string $existingCode, array $controlsOut): string {
        $phpTag = chr(60) . '?php';
        $out    = rtrim($existingCode);

        if ($out === '') {
            $out  = $phpTag . "\r\n";
            $out .= "foreach (glob(__DIR__ . '/mods/*.php') ?: [] as \$__mod) { require_once \$__mod; }\r\n\r\n";
            $out .= "function Form_Load(AvisFormContext \$DLL): void {\r\n";
            $out .= "    \$DLL->exec('MessageBoxA(0, \"I am CVBGOD, and I have given it to you!\", \"Hello from Joe Tron\", 64)');\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Resize(AvisFormContext \$DLL): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Paint(AvisFormContext \$DLL): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_KeyDown(AvisFormContext \$DLL): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Tick(AvisFormContext \$DLL): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Unload(AvisFormContext \$DLL): void {\r\n";
            $out .= "    \$DLL->exec('MessageBoxA(0, \"I am CVBGOD, Thanks for trying CVBPHP!\", \"Good Bye from Joe Tron\", 64)');\r\n";
            $out .= "}\r\n";
        } else {
            $formEvents = ['Form_Load', 'Form_Resize', 'Form_Paint', 'Form_KeyDown', 'Form_Tick', 'Form_Unload'];
            foreach ($formEvents as $ev) {
                if (preg_match('/\bfunction\s+' . preg_quote($ev, '/') . '\b/i', $out) !== 1) {
                    $out .= "\r\n\r\nfunction {$ev}(AvisFormContext \$DLL): void {\r\n}";
                }
            }
        }

        foreach ($controlsOut as $ctrl) {
            $name = preg_replace('/[^A-Za-z0-9_]/', '_', (string)($ctrl['name'] ?? ''));
            if ($name === '') continue;

            foreach ($this->getControlEventNames($ctrl) as $evSuffix) {
                $fnName = "{$name}_{$evSuffix}";
                if (preg_match('/\bfunction\s+' . preg_quote($fnName, '/') . '\b/i', $out) !== 1) {
                    $out .= "\r\n\r\nfunction {$fnName}(AvisFormContext \$DLL): void {\r\n}";
                }
            }
        }

        return rtrim($out) . "\r\n";
    }

    public function buildModStub(string $baseName, string $modFile): string {
        $phpTag = chr(60) . '?php';
        $stub   = $phpTag . "\r\n";
        $stub  .= "// Module: mods\\{$modFile}\r\n";
        $stub  .= "// Project: {$this->st->formName}\r\n\r\n";
        $stub  .= "function {$baseName}_Init(AvisFormContext \$DLL): void {\r\n";
        $stub  .= "    // Initialize module state or controls\r\n";
        $stub  .= "}\r\n";
        return $stub;
    }


    public function exportRunnableApp(?string $overrideCode = null): void {
        $controlsOut = $this->collectControlsSpec();
        $eventsMap   = [
            'Form_Load'    => 'Form_Load',
            'Form_Resize'  => 'Form_Resize',
            'Form_Paint'   => 'Form_Paint',
            'Form_KeyDown' => 'Form_KeyDown',
            'Form_Tick'    => 'Form_Tick',
            'Form_Unload'  => 'Form_Unload',
        ];

        foreach ($controlsOut as $ctrl) {
            $name = $ctrl['name'];
            foreach ($this->getControlEventNames($ctrl) as $evSuffix) {
                $eventsMap["{$name}_{$evSuffix}"] = "{$name}_{$evSuffix}";
            }
        }

        $codeFileName = $this->st->formName . '.code.php';

        $appJson = json_encode([
            'dll'        => 'cbord.dll',
            'preload'    => ['avis_root.dll', 'avis_tracker.dll', 'avis_fio.dll', 'avis_box.dll', 'avis_json.dll', 'comctl32.dll'],
            'codeBehind' => $codeFileName,
            'events'     => $eventsMap,
            'class'      => [
                'name'       => 'AVIS_DESIGNED_' . strtoupper($this->st->formName),
                'style'      => ['CS_HREDRAW', 'CS_VREDRAW'],
                'wndProc'    => ['module' => 'user32.dll', 'symbol' => 'DefWindowProcA'],
                'cursor'     => 'IDC_ARROW',
                'background' => 'COLOR_WINDOW',
            ],
            'window' => [
                'title'  => $this->st->formName,
                'style'  => ['WS_VISIBLE', 'WS_OVERLAPPEDWINDOW'],
                'x'      => 240,
                'y'      => 180,
                'width'  => $this->st->canvasW + 20,
                'height' => $this->st->canvasH + 42,
                'show'   => 'SW_SHOW',
            ],
            'controls' => $controlsOut,
            'procs'    => ['onInit' => [], 'onLoop' => [], 'onCleanup' => []],
            'loop'     => ['peekFlag' => 'PM_REMOVE', 'sleepMs' => 15],
        ], JSON_PRETTY_PRINT);

        $jsonOutPath = $this->st->projectDir . '\\' . $this->st->formName . '.json';
        $rcOutPath   = $this->st->projectDir . '\\' . $this->st->formName . '.rc';
        $avisOutPath = $this->st->projectDir . '\\' . $this->st->formName . '.avis';
        $codeOutPath = $this->st->projectDir . '\\' . $codeFileName;

        $rcText   = '101 RCDATA "' . $this->st->formName . '.json"' . "\r\n";
        $avisText = chr(60) . '?php' . "\r\n"
                  . '$runner = realpath(__DIR__ . \'\\..\\..\\..\\common\\runner.php\');' . "\r\n"
                  . '$rcFile = __DIR__ . \'\\' . $this->st->formName . '.rc\';' . "\r\n"
                  . '$argv = [$runner, $rcFile];' . "\r\n"
                  . '$argc = 2;' . "\r\n"
                  . 'require $runner;' . "\r\n";

        $this->writeFile($jsonOutPath, $appJson);
        $this->writeFile($rcOutPath, $rcText);
        $this->writeFile($avisOutPath, $avisText);

        $codeToWrite = ($overrideCode !== null)
            ? $overrideCode
            : $this->buildCodeBehindStubs($this->readFile($codeOutPath), $controlsOut);
        $this->writeFile($codeOutPath, $codeToWrite);

        $this->st->setStatus("Built app in {$this->st->projectDir} -> {$this->st->formName}.avis");
    }
	    public function writeFile(string $path, string $content): void {
        if ($this->st->fioFfi !== null) {
            $this->st->fioFfi->AvisFio_WriteAllUtf8W($this->st->toWide($path), $content, strlen($content));
        } else {
            file_put_contents($path, $content);
        }
    }

    public function readFile(string $path): string {
        if ($this->st->fioFfi !== null) {
            $wPath = $this->st->toWide($path);
            if ($this->st->fioFfi->AvisFio_FileExistsW($wPath) == 0) {
                return '';
            }
            $outLen = $this->st->fioFfi->new("uint32_t");
            $ptr    = $this->st->fioFfi->AvisFio_ReadAllUtf8W($wPath, FFI::addr($outLen));
            if ($ptr !== null) {
                $str = FFI::string($ptr, (int)$outLen->cdata);
                $this->st->fioFfi->AvisFio_FreeBuffer($ptr);
                return $str;
            }
            return '';
        }
        return file_exists($path) ? (file_get_contents($path) ?: '') : '';
    }
}

