<?php
class AvisDesignerCodeFuncs {
    private AvisDesignerState $st;
    public int $hwnd = 0;
    private array $itemOffsets = [];
    private int $lastSelected = 0;

    public function __construct(AvisDesignerState $st) {
        $this->st = $st;
    }

    public function create(int $hParent, int $x, int $y, int $w, int $h, int $id): int {
        $ffi   = $this->st->win->ffi;
        $hInst = $this->st->win->hInst;

        // 0x50000037 = WS_CHILD | WS_VISIBLE | TVS_HASBUTTONS | TVS_HASLINES | TVS_LINESATROOT | TVS_DISABLEDRAGDROP | TVS_SHOWSELALWAYS
        $this->hwnd = (int)$ffi->CbordExec(
            'CreateWindowExA(0x00000200, "SysTreeView32", "", 0x50000037, ' . $x . ', ' . $y . ', ' . $w . ', ' . $h . ', ' . $hParent . ', ' . $id . ', ' . $hInst . ', 0)'
        );

        if ($this->hwnd > 0) {
            if ($this->st->hUiFont > 0) {
                $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 0x0030, ' . $this->st->hUiFont . ', 1)');
            }
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4381, 0, 1577236)');  // Dark obsidian background
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4382, 0, 11132920)'); // Gold/ivory text
        }
        return $this->hwnd;
    }

    public function resize(int $x, int $y, int $w, int $h): void {
        if ($this->hwnd <= 0) return;
        $this->st->win->ffi->CbordExec(
            'SetWindowPos(' . $this->hwnd . ', 0, ' . $x . ', ' . $y . ', ' . $w . ', ' . $h . ', 20)'
        );
    }

    public function reset(): void {
        $this->hwnd         = 0;
        $this->itemOffsets  = [];
        $this->lastSelected = 0;
    }

    public function refresh(string $codeText, string $ext = 'php'): void {
        if ($this->hwnd <= 0) return;
        $ffi = $this->st->win->ffi;

        // Clear all nodes (TVM_DELETEITEM = 4353, TVI_ROOT = -65536)
        $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4353, 0, -65536)');
        $this->itemOffsets  = [];
        $this->lastSelected = 0;

        $ext       = strtolower(trim($ext, '. '));
        $types     = [];
        $globals   = [];
        $functions = [];

        if ($ext === 'css') {
            if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }
            if (preg_match_all('/^([^{}\/\r\n][^{}\r\n]*?)\s*\{/m', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $sel = trim(preg_replace('/\s+/', ' ', $item[0]));
                    if ($sel !== '') {
                        $types[] = ['offset' => (int)$item[1], 'label' => $sel];
                    }
                }
            }
        } elseif ($ext === 'js') {
            if (preg_match_all('/\bclass\s+([A-Za-z0-9_$]+)/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $types[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }
            if (preg_match_all('/^(?:export\s+)?(?:const|let|var)\s+([A-Za-z0-9_$]+)\s*=\s*(?!(?:async\s*)?(?:\([^)]*\)|[A-Za-z0-9_$]+)\s*=>)/m', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }
            if (preg_match_all('/\bfunction\s+([A-Za-z0-9_$]+)\s*\(/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $functions[] = ['offset' => (int)$item[1], 'label' => $item[0] . '()'];
                }
            }
            if (preg_match_all('/\b(?:const|let|var)\s+([A-Za-z0-9_$]+)\s*=\s*(?:async\s*)?(?:\([^)]*\)|[A-Za-z0-9_$]+)\s*=>/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $functions[] = ['offset' => (int)$item[1], 'label' => $item[0] . '()'];
                }
            }
        } elseif ($ext === 'json') {
            if (preg_match_all('/^\s{0,4}"([^"]+)"\s*:/m', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }
        } else {
            // 1. Types (classes, interfaces, traits, enums)
            if (preg_match_all('/\b(?:class|interface|trait|enum)\s+([A-Za-z0-9_]+)/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $types[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }

            // 2. Constants & Top-Level Globals (const, define, global $var, top-level $var = ...)
            if (preg_match_all('/\bconst\s+([A-Za-z0-9_]+)\s*=/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }
            if (preg_match_all('/\bdefine\s*\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }
            if (preg_match_all('/\bglobal\s+(\$[A-Za-z0-9_]+)/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }
            // Top-level variable assignments (at column 0, outside functions)
            if (preg_match_all('/^(\$[A-Za-z0-9_]+)\s*=/m', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = ['offset' => (int)$item[1], 'label' => $item[0]];
                }
            }

            // 3. Functions
            if (preg_match_all('/\bfunction\s+([A-Za-z0-9_]+)\s*\(/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $functions[] = ['offset' => (int)$item[1], 'label' => $item[0] . '()'];
                }
            }
        }

        // Build the 3 collapsible root sections
        $this->addSection('Types (' . count($types) . ')', $types);
        $this->addSection('Constants & Globals (' . count($globals) . ')', $globals);
        $this->addSection('Functions (' . count($functions) . ')', $functions);
    }

    private function addSection(string $title, array $items): void {
        if ($this->hwnd <= 0) return;
        $ffi = $this->st->win->ffi;

        $hRoot = $this->insertNode(0, $title, -1);
        foreach ($items as $it) {
            $this->insertNode($hRoot, $it['label'], $it['offset']);
        }
        if (count($items) > 0) {
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hRoot . ')'); // TVE_EXPAND
        }
    }

    private function insertNode(int $hParent, string $label, int $offset): int {
        $ffi  = $this->st->win->ffi;
        $text = $label . "\0";
        $tBuf = $ffi->new('char[' . strlen($text) . ']');
        FFI::memcpy($tBuf, $text, strlen($text));
        $tPtr = (int)$ffi->cast('intptr_t', FFI::addr($tBuf))->cdata;

        $tvis    = $ffi->new('uint8_t[96]');
        $tvisPtr = (int)$ffi->cast('intptr_t', FFI::addr($tvis))->cdata;
        $ffi->cast('intptr_t*', FFI::addr($tvis[0]))[0]  = ($hParent === 0) ? -65536 : $hParent;
        $ffi->cast('intptr_t*', FFI::addr($tvis[8]))[0]  = -65534;
        $ffi->cast('uint32_t*', FFI::addr($tvis[16]))[0] = 0x0001;
        $ffi->cast('intptr_t*', FFI::addr($tvis[40]))[0] = $tPtr;

        $hItem = (int)$ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4352, 0, ' . $tvisPtr . ')');
        if ($hItem > 0 && $offset >= 0) {
            $this->itemOffsets[$hItem] = $offset;
        }
        return $hItem;
    }

    public function pollSelection(): int {
        if ($this->hwnd <= 0) return -1;
        $ffi = $this->st->win->ffi;

        // TVM_GETNEXTITEM (4362) with TVGN_CARET (9)
        $sel = (int)$ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4362, 9, 0)');
        if ($sel > 0 && $sel !== $this->lastSelected) {
            $this->lastSelected = $sel;
            if (isset($this->itemOffsets[$sel])) {
                return $this->itemOffsets[$sel];
            }
        }
        return -1;
    }
}
