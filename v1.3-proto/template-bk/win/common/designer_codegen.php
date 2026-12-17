<?php
class AvisDesignerCodeGen {
    private AvisDesignerState $st;

    public function __construct(AvisDesignerState $st) {
        $this->st = $st;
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
        } elseif ($cls === 'EDIT') {
            $filtered = ['Change'];
        } elseif ($cls === 'COMBOBOX') {
            $filtered = ['Change', 'DropDown'];
        } elseif ($cls === 'LISTBOX') {
            $filtered = ['Change', 'Scroll'];
        } elseif ($cls === 'MSCTLS_PROGRESS32') {
            $filtered = ['Change'];
        }

        return array_values(array_unique(array_merge($common, $filtered)));
    }

    public function buildEventsMap(array $controlsOut): array {
        $eventsMap = [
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

        return $eventsMap;
    }

    public function buildCodeBehindStubs(string $existingCode, array $controlsOut): string {
        $phpTag = chr(60) . '?php';
        $out    = rtrim($existingCode);

        if ($out === '') {
            $out  = $phpTag . "\r\n";
            $out .= "foreach (glob(__DIR__ . '/mods/*.php') ?: [] as \$__mod) { require_once \$__mod; }\r\n\r\n";
            $out .= "function Form_Load(AvisFormContext \$ctx): void {\r\n";
            $out .= "    \$ctx->exec('MessageBoxA(0, \"I am CVBGOD, and I have given it to you!\", \"Hello from Joe Tron\", 64)');\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Resize(AvisFormContext \$ctx): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Paint(AvisFormContext \$ctx): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_KeyDown(AvisFormContext \$ctx): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Tick(AvisFormContext \$ctx): void {\r\n";
            $out .= "}\r\n\r\n";
            $out .= "function Form_Unload(AvisFormContext \$ctx): void {\r\n";
            $out .= "    \$ctx->exec('MessageBoxA(0, \"I am CVBGOD, Thanks for trying CVBPHP!\", \"Good Bye from Joe Tron\", 64)');\r\n";
            $out .= "}\r\n";
        } else {
            $formEvents = ['Form_Load', 'Form_Resize', 'Form_Paint', 'Form_KeyDown', 'Form_Tick', 'Form_Unload'];
            foreach ($formEvents as $ev) {
                if (preg_match('/\bfunction\s+' . preg_quote($ev, '/') . '\b/i', $out) !== 1) {
                    $out .= "\r\n\r\nfunction {$ev}(AvisFormContext \$ctx): void {\r\n}";
                }
            }
        }

        foreach ($controlsOut as $ctrl) {
            $name = preg_replace('/[^A-Za-z0-9_]/', '_', (string)($ctrl['name'] ?? ''));
            if ($name === '') continue;

            foreach ($this->getControlEventNames($ctrl) as $evSuffix) {
                $fnName = "{$name}_{$evSuffix}";
                if (preg_match('/\bfunction\s+' . preg_quote($fnName, '/') . '\b/i', $out) !== 1) {
                    $out .= "\r\n\r\nfunction {$fnName}(AvisFormContext \$ctx): void {\r\n}";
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
        $stub  .= "function {$baseName}_Init(AvisFormContext \$ctx): void {\r\n";
        $stub  .= "    // Initialize module state or controls\r\n";
        $stub  .= "}\r\n";
        return $stub;
    }

    public function ensureModLoader(string $codeText): string {
        $phpTag = chr(60) . '?php';
        if (strpos($codeText, '/mods/*.php') !== false) {
            return $codeText;
        }
        $loaderLine = "foreach (glob(__DIR__ . '/mods/*.php') ?: [] as \$__mod) { require_once \$__mod; }\r\n\r\n";
        return (string)preg_replace('/^' . preg_quote($phpTag, '/') . '\s*/i', $phpTag . "\r\n" . $loaderLine, $codeText, 1);
    }
}
