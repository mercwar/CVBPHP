<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Ctags / PHP Symbol TreeView Navigator & File Selection Sync
 * Location: programs\ide\CvbCtagsNavigator.php
 */
final class CvbCtagsNavigator
{
    public const TREE_CTAGS = CvbIdeDocks::TREE_CTAGS; // 244

    public int $hwndTree = 0;

    /** @var array<int, array{label: string, line: int, kind: string}> */
    private array $symbols = array();

    private string $lastSourceHash   = '';
    private string $lastSelectedTag  = '';
    private string $lastExplorerPath = '';

    private function resolveTreeHandle(): int
    {
        if ($this->hwndTree !== 0 && (int) AvisWin32::IsWindow($this->hwndTree) !== 0) {
            return $this->hwndTree;
        }

        if (class_exists('AvisTracker') && method_exists(AvisTracker::class, 'get')) {
            $h = (int) AvisTracker::get('TREE_CTAGS');
            if ($h !== 0 && (int) AvisWin32::IsWindow($h) !== 0) {
                $this->hwndTree = $h;
                return $h;
            }
        }

        return $this->hwndTree;
    }

    public function refreshTree(int|string $arg1 = '', string $arg2 = '', string|bool $arg3 = 'Form1.cvbphp', bool $force = true): void
    {
        if (is_int($arg1)) {
            if ($arg1 !== 0) {
                $this->hwndTree = $arg1;
            }
            $title    = is_string($arg3) && $arg3 !== '' ? $arg3 : 'Form1.cvbphp';
            $isForced = is_bool($arg3) ? $arg3 : $force;
            $this->refreshFromSource($arg2, $title, $isForced);
        } else {
            $title    = ($arg2 !== '') ? $arg2 : 'Form1.cvbphp';
            $isForced = is_bool($arg3) ? $arg3 : $force;
            $this->refreshFromSource($arg1, $title, $isForced);
        }
    }

    public function pollIdeSync(CvbMdiIde $ide): void
    {
        $docks    = $ide->docks;
        $children = $ide->children;

        if ($this->hwndTree === 0 && $docks->hwndCtagsTree !== 0) {
            $this->hwndTree = $docks->hwndCtagsTree;
        }

        if ($docks->hwndTree !== 0) {
            $pickedFile = trim(AvisTree::getSelectedTag($docks->hwndTree));
            if ($pickedFile !== '' && $pickedFile !== $this->lastExplorerPath && is_file($pickedFile)) {
                $this->lastExplorerPath = $pickedFile;
                $content = AvisFio::readText($pickedFile);
                $ide->activeFile = $pickedFile;
                AvisRich::setText($children->hwndRichCode, $content);
                AvisWinCtrl::setText($children->mdiCodeEditor, basename($pickedFile) . ' [Code]');
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                $this->refreshFromSource($content, basename($pickedFile), true);
            }
        }

        if ($children->hwndRichCode !== 0) {
            $liveCode = AvisRich::getText($children->hwndRichCode, 65536);
            $title    = $ide->activeFile !== '' ? basename($ide->activeFile) : 'Form1.cvbphp';
            $this->refreshFromSource($liveCode, $title, false);
        }

        $this->pollSelectionJump($children->hwndRichCode);
    }

    public function refreshFromSource(string $sourceCode, string $fileTitle = 'Form1.cvbphp', bool $force = false): void
    {
        $hwnd = $this->resolveTreeHandle();
        if ($hwnd === 0) {
            return;
        }

        $hash = md5($fileTitle . "\0" . $sourceCode);
        if (!$force && $hash === $this->lastSourceHash) {
            return;
        }
        $this->lastSourceHash  = $hash;
        $this->lastSelectedTag = '';

        $this->symbols = $this->extractSymbols($sourceCode);

        $baseName  = ($fileTitle !== '' ? basename($fileTitle) : 'Form1.cvbphp');
        $rootLabel = sprintf('%s (%d symbols)', $baseName, count($this->symbols));

        // Build pipe-delimited spec: "parentTag|label|tagPath|isFolder"
        $specLines   = array();
        $specLines[] = "|{$rootLabel}|root|1";

        $currentClassTag = 'root';
        foreach ($this->symbols as $idx => $sym) {
            $safeLabel = str_replace(array('|', "\r", "\n"), array('/', '', ''), sprintf('%s  [Ln %d]', $sym['label'], $sym['line']));
            $lineTag   = (string) $sym['line'];

            if ($sym['kind'] === 'class') {
                $classTag        = 'class_' . $idx . '_' . $lineTag;
                $specLines[]     = "root|{$safeLabel}|{$classTag}|1";
                $currentClassTag = $classTag;
            } elseif ($sym['kind'] === 'method' && $currentClassTag !== 'root') {
                $specLines[] = "{$currentClassTag}|{$safeLabel}|{$lineTag}|0";
            } else {
                $specLines[] = "root|{$safeLabel}|{$lineTag}|0";
            }
        }

        AvisTree::clear($hwnd);
        AvisTree::loadSpec($hwnd, implode("\n", $specLines) . "\n");

        // Expand root & class nodes via AvisTree_FindByTagA + AvisTree::expand
        $hRoot = (int) AvisCore::invoke('avis_tree.dll', 'AvisTree_FindByTagA', $hwnd, 'root');
        if ($hRoot !== 0) {
            AvisTree::expand($hwnd, $hRoot, 1);
        }
        foreach ($this->symbols as $idx => $sym) {
            if ($sym['kind'] === 'class') {
                $classTag = 'class_' . $idx . '_' . $sym['line'];
                $hCls     = (int) AvisCore::invoke('avis_tree.dll', 'AvisTree_FindByTagA', $hwnd, $classTag);
                if ($hCls !== 0) {
                    AvisTree::expand($hwnd, $hCls, 1);
                }
            }
        }

        AvisWin32::InvalidateRect($hwnd, 0, true);
    }

    public function jumpToSelected(int $hwndEditor): bool
    {
        $hwnd = $this->resolveTreeHandle();
        if ($hwnd === 0 || $hwndEditor === 0) {
            return false;
        }

        $tag = AvisTree::getSelectedTag($hwnd);
        if ($tag === '' || !is_numeric($tag) || (int) $tag < 1) {
            return false;
        }

        return $this->scrollToLine($hwndEditor, (int) $tag);
    }

    public function pollSelectionJump(int $hwndEditor): void
    {
        $hwnd = $this->resolveTreeHandle();
        if ($hwnd === 0 || $hwndEditor === 0) {
            return;
        }

        $tag = AvisTree::getSelectedTag($hwnd);
        if ($tag !== '' && $tag !== $this->lastSelectedTag) {
            $this->lastSelectedTag = $tag;
            if (is_numeric($tag) && (int) $tag >= 1) {
                $this->scrollToLine($hwndEditor, (int) $tag);
            }
        }
    }

    private function scrollToLine(int $hwndEditor, int $targetLine): bool
    {
        $src   = AvisRich::getText($hwndEditor, 65536);
        $lines = preg_split('/\r\n|\r|\n/', $src);
        if (!is_array($lines)) {
            return false;
        }

        $offset = 0;
        $limit  = min($targetLine - 1, count($lines));
        for ($i = 0; $i < $limit; $i++) {
            $offset += strlen($lines[$i]) + 2;
        }

        AvisWin32::SendMessageA($hwndEditor, 0x00B1, $offset, $offset);
        AvisWin32::SendMessageA($hwndEditor, 0x00B7, 0, 0);
        AvisWin32::SetFocus($hwndEditor);
        return true;
    }

    /**
     * @return array<int, array{label: string, line: int, kind: string}>
     */
    private function extractSymbols(string $source): array
    {
        $results = array();
        $lines   = preg_split('/\r\n|\r|\n/', $source);
        if (!is_array($lines)) {
            return $results;
        }

        $braceDepth   = 0;
        $classEndLine = -1;

        foreach ($lines as $zeroIdx => $rawLine) {
            $lineNo = $zeroIdx + 1;
            $line   = trim($rawLine);

            if ($line === '' || str_starts_with($line, '//') || str_starts_with($line, '#') || str_starts_with($line, '*')) {
                $braceDepth += substr_count($rawLine, '{') - substr_count($rawLine, '}');
                continue;
            }

            if (preg_match('/^(?:final\s+|abstract\s+)?(?:class|interface|trait|enum)\s+([A-Za-z_][A-Za-z0-9_]*)/i', $line, $m)) {
                $results[] = array(
                    'label' => 'class ' . $m[1],
                    'line'  => $lineNo,
                    'kind'  => 'class',
                );
                $classEndLine = $braceDepth;
            } elseif (preg_match('/^(?:public|protected|private)?\s*(?:static\s+)?const\s+([A-Za-z_][A-Za-z0-9_]*)/i', $line, $m)) {
                $results[] = array(
                    'label' => 'const ' . $m[1],
                    'line'  => $lineNo,
                    'kind'  => 'const',
                );
            } elseif (preg_match('/^(?:(?:public|protected|private|static|final|abstract)\s+)*function\s+&?\s*([A-Za-z_][A-Za-z0-9_]*)\s*\(/i', $line, $m)) {
                $isMethod  = ($classEndLine >= 0 && $braceDepth > $classEndLine);
                $results[] = array(
                    'label' => $m[1] . '()',
                    'line'  => $lineNo,
                    'kind'  => $isMethod ? 'method' : 'function',
                );
            }

            $braceDepth += substr_count($rawLine, '{') - substr_count($rawLine, '}');
            if ($classEndLine >= 0 && $braceDepth <= $classEndLine) {
                $classEndLine = -1;
            }
        }

        return $results;
    }
}
