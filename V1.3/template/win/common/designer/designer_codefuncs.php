<?php
class AvisDesignerCodeFuncs {
    private AvisDesignerState $st;
    public int $hwnd = 0;
    private array $itemOffsets = array();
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
        $this->itemOffsets  = array();
        $this->lastSelected = 0;
    }

    public function refresh(string $codeText, string $ext = ''): void {
        if ($this->hwnd <= 0) return;
        $ffi = $this->st->win->ffi;

        // Clear all nodes (TVM_DELETEITEM = 4353, TVI_ROOT = -65536)
        $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4353, 0, -65536)');
        $this->itemOffsets  = array();
        $this->lastSelected = 0;

        $ext     = strtolower(trim($ext, '. '));
        $trimmed = ltrim($codeText);

        // Auto-detect structured resource formats when $ext is omitted
        if ($ext === '') {
            if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                $ext = 'json';
            } elseif (str_starts_with($trimmed, '<') && !str_starts_with($trimmed, '<?php')) {
                $ext = 'xml';
            } elseif (preg_match('/^\d+\s+RCDATA\b/m', $trimmed)) {
                $ext = 'rc';
            }
        }

        // Route structured resource files to the unified nested node tree
        if (in_array($ext, array('json', 'avis', 'xml', 'html', 'rc', 'ini', 'cfg'), true)) {
            $treeNodes = $this->parseResourceTree($codeText, $ext);
            $this->renderNestedNodes(0, $treeNodes, 0);
            return;
        }

        // Otherwise build the 3-section code symbol tree (Types / Globals / Functions)
        $types     = array();
        $globals   = array();
        $functions = array();

        if ($ext === 'css') {
            if (preg_match_all('/(--[A-Za-z0-9_-]+)\s*:/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/^([^{}\/\r\n][^{}\r\n]*?)\s*\{/m', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $sel = trim(preg_replace('/\s+/', ' ', $item[0]));
                    if ($sel !== '') {
                        $types[] = array('offset' => (int)$item[1], 'label' => $sel);
                    }
                }
            }
        } elseif ($ext === 'js') {
            if (preg_match_all('/\bclass\s+([A-Za-z0-9_$]+)/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $types[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/^(?:export\s+)?(?:const|let|var)\s+([A-Za-z0-9_$]+)\s*=\s*(?!(?:async\s*)?(?:\([^)]*\)|[A-Za-z0-9_$]+)\s*=>)/m', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/\bfunction\s+([A-Za-z0-9_$]+)\s*\(/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $functions[] = array('offset' => (int)$item[1], 'label' => $item[0] . '()');
                }
            }
            if (preg_match_all('/\b(?:const|let|var)\s+([A-Za-z0-9_$]+)\s*=\s*(?:async\s*)?(?:\([^)]*\)|[A-Za-z0-9_$]+)\s*=>/', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $functions[] = array('offset' => (int)$item[1], 'label' => $item[0] . '()');
                }
            }
        } else {
            if (preg_match_all('/\b(?:class|interface|trait|enum)\s+([A-Za-z0-9_]+)/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $types[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/\bconst\s+([A-Za-z0-9_]+)\s*=/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/\bdefine\s*\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/\bglobal\s+(\$[A-Za-z0-9_]+)/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/^(\$[A-Za-z0-9_]+)\s*=/m', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $globals[] = array('offset' => (int)$item[1], 'label' => $item[0]);
                }
            }
            if (preg_match_all('/\bfunction\s+([A-Za-z0-9_]+)\s*\(/i', $codeText, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $item) {
                    $functions[] = array('offset' => (int)$item[1], 'label' => $item[0] . '()');
                }
            }
        }

        $this->addSection('Types (' . count($types) . ')', $types);
        $this->addSection('Constants & Globals (' . count($globals) . ')', $globals);
        $this->addSection('Functions (' . count($functions) . ')', $functions);
    }

    private function parseResourceTree(string $text, string $ext): array {
        if ($ext === 'json' || $ext === 'avis') {
            return $this->parseJsonNestedNodes($text);
        }
        if ($ext === 'xml' || $ext === 'html') {
            return $this->parseXmlNestedNodes($text);
        }
        if ($ext === 'rc') {
            return $this->parseRcNodes($text);
        }
        return $this->parseIniNestedNodes($text);
    }

    private function parseJsonNestedNodes(string $text): array {
        $len    = strlen($text);
        $i      = 0;
        $root   = array();
        $stack  = array(&$root);
        $types  = array('object');
        $arrIdx = array(0);

        $pendingKey    = '';
        $pendingOffset = 0;

        while ($i < $len) {
            $ch = $text[$i];

            if ($ch === ' ' || $ch === "\t" || $ch === "\r" || $ch === "\n" || $ch === ',') {
                $i++;
                continue;
            }

            if ($ch === '"') {
                $strStart = $i;
                $i++;
                $val = '';
                while ($i < $len) {
                    if ($text[$i] === '\\' && ($i + 1) < $len) {
                        $val .= $text[$i + 1];
                        $i += 2;
                        continue;
                    }
                    if ($text[$i] === '"') {
                        $i++;
                        break;
                    }
                    $val .= $text[$i];
                    $i++;
                }

                $j = $i;
                while ($j < $len && ($text[$j] === ' ' || $text[$j] === "\t" || $text[$j] === "\r" || $text[$j] === "\n")) {
                    $j++;
                }

                if ($j < $len && $text[$j] === ':') {
                    $pendingKey    = $val;
                    $pendingOffset = $strStart;
                    $i             = $j + 1;
                } else {
                    if ($pendingKey !== '') {
                        $topIdx = count($stack) - 1;
                        $stack[$topIdx][] = array(
                            'label'    => $pendingKey,
                            'offset'   => $pendingOffset,
                            'children' => array(),
                        );
                        if ($topIdx >= 1 && ($pendingKey === 'name' || $pendingKey === 'id') && $val !== '') {
                            $parentArrIdx = count($stack[$topIdx - 1]) - 1;
                            if ($parentArrIdx >= 0 && str_starts_with($stack[$topIdx - 1][$parentArrIdx]['label'], '[')) {
                                $stack[$topIdx - 1][$parentArrIdx]['label'] .= ' ' . $val;
                            }
                        }
                        $pendingKey = '';
                    }
                }
                continue;
            }

            if ($ch === '{' || $ch === '[') {
                $isArr  = ($ch === '[');
                $topIdx = count($stack) - 1;

if ($pendingKey !== '') {
$label = $isArr ? "{$pendingKey} []" : $pendingKey;
$stack[$topIdx][] = array(
'label'    => $label,
'offset'   => $pendingOffset,
'children' => array(),
);
$lastChildIdx = count($stack[$topIdx]) - 1;
$stack[]      = &$stack[$topIdx][$lastChildIdx]['children'];
$types[]      = $isArr ? 'array' : 'object';
$arrIdx[]     = 0;
$pendingKey   = '';
} elseif ($types[$topIdx] === 'array') {
$idxNum = $arrIdx[$topIdx]++;
$stack[$topIdx][] = array(
'label'    => "[{$idxNum}]",
'offset'   => $i,
'children' => array(),
);
$lastChildIdx = count($stack[$topIdx]) - 1;
$stack[]      = &$stack[$topIdx][$lastChildIdx]['children'];
$types[]      = $isArr ? 'array' : 'object';
$arrIdx[]     = 0;
}
$i++;
continue;
}
if ($ch === '}' || $ch === ']') {
if (count($stack) > 1) {
array_pop($stack);
array_pop($types);
array_pop($arrIdx);
}
$pendingKey = '';
$i++;
continue;
}
if ($pendingKey !== '') {
$topIdx = count($stack) - 1;
$stack[$topIdx][] = array(
'label'    => $pendingKey,
'offset'   => $pendingOffset,
'children' => array(),
);
$pendingKey = '';
}
while ($i < $len && strpos(",]} \t\r\n", $text[$i]) === false) {
$i++;
}
}
return $root;
}
private function parseXmlNestedNodes(string $text): array {
$root  = array();
$stack = array(&$root);
if (preg_match_all('/<(/?)([A-Za-z0-9_:-]+)([^>]*)>/', $text, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
foreach ($matches as $m) {
$isClose   = ($m[1][0] === '/');
$tagName   = $m[2][0];
$attrs     = $m[3][0];
$offset    = (int)$m[0][1];
$selfClose = str_ends_with(trim($attrs), '/');
if ($isClose) {
if (count($stack) > 1) {
array_pop($stack);
}
continue;
}
$topIdx = count($stack) - 1;
$stack[$topIdx][] = array(
'label'    => "<{$tagName}>",
'offset'   => $offset,
'children' => array(),
);
if (!$selfClose) {
$lastIdx = count($stack[$topIdx]) - 1;
$stack[] = &$stack[$topIdx][$lastIdx]['children'];
}
}
}
return $root;
}
private function parseIniNestedNodes(string $text): array {
$root      = array();
$curSecIdx = -1;
$offset    = 0;
foreach (preg_split("/\r\n|\n|\r/", $text) as $line) {
$trim = trim($line);
if ($trim !== '' && $trim[0] !== ';' && $trim[0] !== '#') {
if (preg_match('/^([^]+)]/', $trim, $m)) {
$root[] = array(
'label'    => '[' . $m[1] . ']',
'offset'   => $offset,
'children' => array(),
);
$curSecIdx = count($root) - 1;
} elseif (preg_match('/^([A-Za-z0-9_.-]+)\s*=/', $trim, $m)) {
$node = array('label' => $m[1], 'offset' => $offset, 'children' => array());
if ($curSecIdx >= 0) {
$root[$curSecIdx]['children'][] = $node;
} else {
$root[] = $node;
}
}
}
$offset += strlen($line) + 1;
}
return $root;
}
private function parseRcNodes(string $text): array {
$root   = array();
$offset = 0;
foreach (preg_split("/\r\n|\n|\r/", $text) as $line) {
$trim = trim($line);
if ($trim !== '' && !str_starts_with($trim, '//') && !str_starts_with($trim, '#')) {
if (preg_match('/^([A-Za-z0-9_]+)\s+([A-Za-z0-9_]+)/', $trim, $m)) {
$root[] = array(
'label'    => "{$m[1]} ({$m[2]})",
'offset'   => $offset,
'children' => array(),
);
}
}
$offset += strlen($line) + 1;
}
return $root;
}
private function renderNestedNodes(int $hParent, array $nodes, int $depth): void {
if ($this->hwnd <= 0) return;
$ffi = $this->st->win->ffi;
foreach ($nodes as $node) {
$hItem = $this->insertNode($hParent, $node['label'], (int)$node['offset']);
if (!empty($node['children'])) {
$this->renderNestedNodes($hItem, $node['children'], $depth + 1);
if ($depth < 2) {
$ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hItem . ')');
}
}
}
}
private function addSection(string $title, array $items): void {
if ($this->hwnd <= 0) return;
$ffi = $this->st->win->ffi;
$hRoot = $this->insertNode(0, $title, -1);
foreach ($items as $it) {
$this->insertNode($hRoot, $it['label'], $it['offset']);
}
if (count($items) > 0) {
$ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hRoot . ')');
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