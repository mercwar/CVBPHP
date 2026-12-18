<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Right-Dock Hierarchy TreeView (Project -> Window -> Controls + File History)
 * Location: programs\ide\CvbDesignerTreeDock.php
 */
final class CvbDesignerTreeDock
{
    public const TREE_DESIGNER_CTRLS = 4110;
    private const REG_HISTORY_KEY    = 'HKCU\\Software\\Mercwar\\CVBPHP\\v1.4\\FileHistory';
    private const MAX_FILE_HISTORY   = 20;

    // Win32 TreeView Constants
    private const TVS_HASBUTTONS     = 0x0001;
    private const TVS_HASLINES       = 0x0002;
    private const TVS_LINESATROOT    = 0x0004;
    private const TVS_SHOWSELALWAYS  = 0x0020;

    private const TVM_DELETEITEM     = 0x1101;
    private const TVM_EXPAND         = 0x1102;
    private const TVM_INSERTITEMA    = 0x1100;
    private const TVM_SETBKCOLOR     = 0x111D;
    private const TVM_SETTEXTCOLOR   = 0x111E;
    private const TVI_ROOT           = -65536; // 0xFFFF0000
    private const TVI_LAST           = -65534; // 0xFFFF0002
    private const TVE_EXPAND         = 0x0002;

    public int $hwndTree = 0;

    /** @var string[] */
    private array $fileHistory = array();

    /** @var array<int, array{kind: string, value: string, index: int}> */
    private array $nodeMap = array();

    public function __construct()
    {
        $this->loadHistoryFromRegistry();
    }

    public function create(int $hwndParent, int $x, int $y, int $w, int $h): int
    {
        $style = self::TVS_HASBUTTONS
            | self::TVS_HASLINES
            | self::TVS_LINESATROOT
            | self::TVS_SHOWSELALWAYS
            | 0x00800000 // WS_BORDER
            | 0x04000000; // WS_CLIPSIBLINGS

        $this->hwndTree = AvisWinCtrl::createControl(
            $hwndParent,
            'SysTreeView32',
            self::TREE_DESIGNER_CTRLS,
            '',
            $x,
            $y,
            $w,
            $h,
            $style
        );

        if ($this->hwndTree !== 0) {
            // Dark IDE theme colors (BGR format: #161B22 background, #E6EDF3 text)
            AvisWin32::SendMessageA($this->hwndTree, self::TVM_SETBKCOLOR, 0, 0x00221B16);
            AvisWin32::SendMessageA($this->hwndTree, self::TVM_SETTEXTCOLOR, 0, 0x00F3EDE6);
        }

        return $this->hwndTree;
    }

    public function resize(int $x, int $y, int $w, int $h): void
    {
        if ($this->hwndTree !== 0) {
            AvisWinCtrl::setBounds($this->hwndTree, $x, $y, $w, $h);
        }
    }

    public function recordOpenedFile(string $filePath): void
    {
        $clean = trim($filePath);
        if ($clean === '') {
            return;
        }

        $this->fileHistory = array_values(array_filter(
            $this->fileHistory,
            static fn(string $item): bool => strcasecmp($item, $clean) !== 0
        ));
        array_unshift($this->fileHistory, $clean);
        $this->fileHistory = array_slice($this->fileHistory, 0, self::MAX_FILE_HISTORY);
        $this->saveHistoryToRegistry();
    }

    /**
     * @return string[]
     */
    public function getFileHistory(): array
    {
        return $this->fileHistory;
    }

    /**
     * Rebuilds the TreeView:
     *  - Project (<projectName>)
     *      - Window (<formTitle>)
     *          - [TYPE] name ("caption")
     *  - File History (<count>)
     *      - <filename>
     *
     * @param array<int, array<string, mixed>> $controls
     */
    public function rebuild(string $projectName, string $formTitle, array $controls): void
    {
        if ($this->hwndTree === 0 || (int) AvisWin32::IsWindow($this->hwndTree) === 0) {
            return;
        }

        $this->nodeMap = array();
        // TVI_ROOT = 0xFFFF0000 (32-bit unsigned)
        AvisWin32::SendMessageA($this->hwndTree, self::TVM_DELETEITEM, 0, 0xFFFF0000);

        // 1. Project Root Node
        $hProject = $this->insertNode(0, 'Project: ' . ($projectName !== '' ? $projectName : 'Form1.cvbphp'));
        if ($hProject !== 0) {
            $this->nodeMap[$hProject] = array('kind' => 'project', 'value' => $projectName, 'index' => -1);

            // 2. Window Node under Project
            $hWindow = $this->insertNode($hProject, 'Window: ' . ($formTitle !== '' ? $formTitle : 'Form1'));
            if ($hWindow !== 0) {
                $this->nodeMap[$hWindow] = array('kind' => 'window', 'value' => $formTitle, 'index' => -1);

                // 3. Control Nodes under Window
                foreach ($controls as $idx => $ctrl) {
                    $type    = strtoupper((string) ($ctrl['win32Type'] ?? $ctrl['type'] ?? 'CONTROL'));
                    $name    = (string) ($ctrl['name'] ?? ('Control' . ($idx + 1)));
                    $caption = (string) ($ctrl['caption'] ?? $ctrl['text'] ?? '');
                    $label   = "[{$type}] {$name}" . ($caption !== '' ? " (\"{$caption}\")" : '');

                    $hCtrl = $this->insertNode($hWindow, $label);
                    if ($hCtrl !== 0) {
                        $this->nodeMap[$hCtrl] = array(
                            'kind'  => 'control',
                            'value' => $name,
                            'index' => (int) $idx,
                        );
                    }
                }
                AvisWin32::SendMessageA($this->hwndTree, self::TVM_EXPAND, self::TVE_EXPAND, $hWindow);
            }
            AvisWin32::SendMessageA($this->hwndTree, self::TVM_EXPAND, self::TVE_EXPAND, $hProject);
        }

        // 4. File History Root Node
        $histCount = count($this->fileHistory);
        $hHistRoot = $this->insertNode(0, "File History ({$histCount})");
        if ($hHistRoot !== 0) {
            $this->nodeMap[$hHistRoot] = array('kind' => 'history_root', 'value' => '', 'index' => -1);
            foreach ($this->fileHistory as $idx => $fullPath) {
                $baseName = basename($fullPath);
                $hFile    = $this->insertNode($hHistRoot, $baseName);
                if ($hFile !== 0) {
                    $this->nodeMap[$hFile] = array(
                        'kind'  => 'history_file',
                        'value' => $fullPath,
                        'index' => (int) $idx,
                    );
                }
            }
            AvisWin32::SendMessageA($this->hwndTree, self::TVM_EXPAND, self::TVE_EXPAND, $hHistRoot);
        }
    }

    /**
     * @return array{kind: string, value: string, index: int}|null
     */
    public function getNodeMeta(int $hTreeItem): ?array
    {
        return $this->nodeMap[$hTreeItem] ?? null;
    }

    private function insertNode(int $hParent, string $text): int
    {
        if (class_exists('AvisTree') && method_exists('AvisTree', 'insertItem')) {
            return (int) AvisTree::insertItem($this->hwndTree, $hParent, $text);
        }

        // Pack 64-bit TVINSERTSTRUCTA:
        // hParent (Q), hInsertAfter (Q), TVITEMA: mask(L), hItem(Q), state(L), stateMask(L), pszText(P), cchTextMax(l), iImage(l), iSelectedImage(l), cChildren(l), lParam(Q)
        $parentVal = ($hParent === 0) ? 0xFFFFFFFFFFFF0000 : $hParent;
        $lastVal   = 0xFFFFFFFFFFFF0002;
        $cStr      = $text . "\0";
        $strPtr    = AvisWin32::strPtr($cStr);

        $tvInsert = pack(
            'QQLQLLPllllQ',
            $parentVal,
            $lastVal,
            0x0001, // TVIF_TEXT
            0,
            0,
            0,
            $strPtr,
            strlen($text),
            0,
            0,
            0,
            0
        );

        return (int) AvisWin32::SendMessageStrA($this->hwndTree, self::TVM_INSERTITEMA, 0, $tvInsert);
    }

    private function loadHistoryFromRegistry(): void
    {
        $raw = '';
        if (class_exists('AvisRegState') && method_exists('AvisRegState', 'getString')) {
            $raw = (string) AvisRegState::getString(self::REG_HISTORY_KEY, 'RecentFiles', '');
        }
        if ($raw === '') {
            return;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $this->fileHistory = array_values(array_filter($decoded, 'is_string'));
        }
    }

    private function saveHistoryToRegistry(): void
    {
        $json = json_encode($this->fileHistory, JSON_UNESCAPED_SLASHES) ?: '[]';
        if (class_exists('AvisRegState') && method_exists('AvisRegState', 'setString')) {
            AvisRegState::setString(self::REG_HISTORY_KEY, 'RecentFiles', $json);
        }
    }
}
