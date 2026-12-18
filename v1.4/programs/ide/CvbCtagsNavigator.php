<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — PHP / AVIS Ctags Symbol Parser & TreeView Navigator
 * Location: programs\ide\CvbCtagsNavigator.php
 */
final class CvbCtagsNavigator
{
    /** @var array<int, array{kind: string, name: string, line: int, label: string}> */
    private array $symbols = [];

    /** @var array<int, int> Maps TreeView HTREEITEM handle -> 1-based line number */
    private array $itemLineMap = [];

    private string $lastHash = '';

    /**
     * Parses classes, interfaces, traits, constants, and functions from PHP/AVIS source code.
     *
     * @return array<int, array{kind: string, name: string, line: int, label: string}>
     */
    public function parseCode(string $code): array
    {
        $lines   = preg_split('/\r\n|\r|\n/', $code) ?: [];
        $found   = [];
        $curType = '';

        foreach ($lines as $idx => $rawLine) {
            $lineNum = $idx + 1;
            $line    = trim($rawLine);

            if ($line === '' || str_starts_with($line, '//') || str_starts_with($line, '#') || str_starts_with($line, '*')) {
                continue;
            }

            // Match class / final class / abstract class / interface / trait
            if (preg_match('/^(?:final\s+|abstract\s+)?(class|interface|trait)\s+([A-Za-z_][A-Za-z0-9_]*)/i', $line, $m)) {
                $kind    = strtolower($m[1]);
                $name    = $m[2];
                $curType = $name;
                $found[] = [
                    'kind'  => $kind,
                    'name'  => $name,
                    'line'  => $lineNum,
                    'label' => sprintf('[%s] %s  (L%d)', strtoupper($kind), $name, $lineNum),
                ];
                continue;
            }

            // Match class constants: const FOO = ...
            if (preg_match('/^(?:public\s+|protected\s+|private\s+)?const\s+([A-Z0-9_]+)\s*=/i', $line, $m)) {
                $name    = $m[1];
                $prefix  = ($curType !== '') ? ($curType . '::') : '';
                $found[] = [
                    'kind'  => 'const',
                    'name'  => $prefix . $name,
                    'line'  => $lineNum,
                    'label' => sprintf('[CONST] %s%s  (L%d)', $prefix, $name, $lineNum),
                ];
                continue;
            }

            // Match functions / methods: function bar(...)
            if (preg_match('/^(?:(?:public|protected|private|static|final|abstract)\s+)*function\s+&?\s*([A-Za-z_][A-Za-z0-9_]*)\s*\(/i', $line, $m)) {
                $name    = $m[1];
                $prefix  = ($curType !== '') ? ($curType . '->') : '';
                $found[] = [
                    'kind'  => 'function',
                    'name'  => $prefix . $name,
                    'line'  => $lineNum,
                    'label' => sprintf('[FN] %s%s()  (L%d)', $prefix, $name, $lineNum),
                ];
            }
        }

        $this->symbols = $found;
        return $found;
    }

    /**
     * Rebuilds the Ctags TreeView whenever source code changes (or when $force = true).
     */
    private static function insertTreeNode(int $hwndTree, int $parent, string $text): int
    {
        if (method_exists(AvisTree::class, 'addItem')) {
            return (int) AvisTree::addItem($hwndTree, $parent, $text);
        }
        if (method_exists(AvisTree::class, 'insertItem')) {
            return (int) AvisTree::insertItem($hwndTree, $parent, $text);
        }
        if (method_exists(AvisTree::class, 'add')) {
            return (int) AvisTree::add($hwndTree, $parent, $text);
        }
        if (method_exists(AvisTree::class, 'addNode')) {
            return (int) AvisTree::addNode($hwndTree, $parent, $text);
        }
        return 0;
    }

    /**
     * Rebuilds the Ctags TreeView whenever source code changes (or when $force = true).
     */
    public function refreshTree(int $hwndTree, string $code, bool $force = false): void
    {
        if ($hwndTree === 0) {
            return;
        }

        $hash = md5($code);
        if (!$force && $hash === $this->lastHash) {
            return;
        }
        $this->lastHash = $hash;

        $this->parseCode($code);
        $this->itemLineMap = [];

        if (method_exists(AvisTree::class, 'clear')) {
            AvisTree::clear($hwndTree);
        } else {
            // TVM_DELETEITEM = 0x1101, TVI_ROOT = -0x10000
            AvisWin32::SendMessageA($hwndTree, 0x1101, 0, -65536);
        }

        if (empty($this->symbols)) {
            self::insertTreeNode($hwndTree, 0, '(No functions or classes found)');
            return;
        }

        $rootNode  = self::insertTreeNode($hwndTree, 0, sprintf('Symbols (%d)', count($this->symbols)));
        $classNode = 0;

        foreach ($this->symbols as $sym) {
            if ($sym['kind'] === 'class' || $sym['kind'] === 'interface' || $sym['kind'] === 'trait') {
                $classNode = self::insertTreeNode($hwndTree, $rootNode, $sym['label']);
                if ($classNode !== 0) {
                    $this->itemLineMap[$classNode] = $sym['line'];
                }
            } else {
                $parent = ($classNode !== 0) ? $classNode : $rootNode;
                $hItem  = self::insertTreeNode($hwndTree, $parent, $sym['label']);
                if ($hItem !== 0) {
                    $this->itemLineMap[$hItem] = $sym['line'];
                }
            }
        }

        // Expand root & class nodes (TVM_EXPAND = 0x1102, TVE_EXPAND = 0x0002)
        if ($rootNode !== 0) {
            AvisWin32::SendMessageA($hwndTree, 0x1102, 0x0002, $rootNode);
        }
        if ($classNode !== 0) {
            AvisWin32::SendMessageA($hwndTree, 0x1102, 0x0002, $classNode);
        }
    }


    /**
     * Resolves the currently selected Ctags TreeView node to a 1-based line number (or 0 if none).
     */
    public function getSelectedLine(int $hwndTree): int
    {
        if ($hwndTree === 0) {
            return 0;
        }

        // TVM_GETNEXTITEM = 0x110A, TVGN_CARET = 0x0009
        $hSelected = (int) AvisWin32::SendMessageA($hwndTree, 0x110A, 0x0009, 0);
        if ($hSelected !== 0 && isset($this->itemLineMap[$hSelected])) {
            return $this->itemLineMap[$hSelected];
        }

        // Fallback: parse "(L123)" from selected item text if AvisTree::getSelectedText exists
        if (method_exists(AvisTree::class, 'getSelectedText')) {
            $txt = (string) AvisTree::getSelectedText($hwndTree);
            if (preg_match('/\(L(\d+)\)/', $txt, $m)) {
                return (int) $m[1];
            }
        }

        return 0;
    }

    /**
     * Jumps the AvisRich code editor caret and scroll view to $lineNum (1-based) and focuses it.
     */
    public static function jumpToLine(int $hwndRichCode, int $lineNum): void
    {
        if ($hwndRichCode === 0 || $lineNum <= 0) {
            return;
        }

        $code  = AvisRich::getText($hwndRichCode, 262144);
        $lines = preg_split('/\r\n|\r|\n/', $code) ?: [];
        $charOffset = 0;
        $maxIdx     = min($lineNum - 1, count($lines));

        for ($i = 0; $i < $maxIdx; $i++) {
            $charOffset += strlen($lines[$i]) + 2; // \r\n
        }

        $lineLen = isset($lines[$maxIdx]) ? strlen($lines[$maxIdx]) : 0;

        // EM_SETSEL (0x00B1) + EM_SCROLLCARET (0x00B7)
        AvisWin32::SendMessageA($hwndRichCode, 0x00B1, $charOffset, $charOffset + $lineLen);
        AvisWin32::SendMessageA($hwndRichCode, 0x00B7, 0, 0);
        if (method_exists(AvisWin32::class, 'SetFocus')) {
            AvisWin32::SetFocus($hwndRichCode);
        }
    }
}
