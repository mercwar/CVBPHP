<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbContextMenu.php';
require_once __DIR__ . '\\CvbProjectWorkspace.php';

/**
 * CVBPHP v1.4 — Right-Dock Designer TreeView (Project Folders, Files, Window Controls & Context Menu)
 * Location: programs\ide\CvbDesignerTreeDock.php
 */
final class CvbDesignerTreeDock
{
    public const TREE_DESIGNER_CTRLS = 401;

    // Context Menu Command IDs
    public const CTX_CREATE_PROJECT  = 4501;
    public const CTX_NEW_FILE        = 4502;
    public const CTX_SAVE_FILE       = 4503;
    public const CTX_DELETE_FILE     = 4504;
    public const CTX_DELETE_CTRL     = 4505;

    private const MAX_FILE_HISTORY   = 20;

    public int $hwndTree = 0;
    public CvbProjectWorkspace $workspace;

    /** @var string[] */
    private array $fileHistory = array();
    private string $historyFile;

    public function __construct(?string $rootDir = null)
    {
        $base = $rootDir ?? dirname(__DIR__, 2);
        $this->workspace = new CvbProjectWorkspace($base);

        $dir = $base . DIRECTORY_SEPARATOR . 'builds' . DIRECTORY_SEPARATOR . 'wv2_profile';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $this->historyFile = $dir . DIRECTORY_SEPARATOR . 'file_history.json';
        $this->loadHistory();
    }

    public function create(int $hwndFrame, int $x, int $y, int $w, int $h): int
    {
        $this->hwndTree = AvisTree::create($hwndFrame, self::TREE_DESIGNER_CTRLS, $x, $y, $w, $h, 1);
        AvisTracker::bind('TREE_DESIGNER_CTRLS', $this->hwndTree);
        return $this->hwndTree;
    }

    public function resize(int $x, int $y, int $w, int $h): void
    {
        if ($this->hwndTree !== 0) {
            AvisTree::resize($this->hwndTree, $x, $y, $w, $h);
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
        $this->saveHistory();
    }

    public function getSelectedTag(): string
    {
        return $this->hwndTree !== 0 ? AvisTree::getSelectedTag($this->hwndTree) : '';
    }

    /**
     * Opens a contextual right-click popup tailored to the currently selected TreeView node.
     */
    public function showContextMenu(int $hwndOwner): int
    {
        $tag       = $this->getSelectedTag();
        $isFile    = str_starts_with($tag, 'projfile:') || str_starts_with($tag, 'file:');
        $isControl = str_starts_with($tag, 'ctrl:');

        $menu = CvbContextMenu::create()
            ->addItem(self::CTX_CREATE_PROJECT, 'Create Project Folder...')
            ->addItem(self::CTX_NEW_FILE, 'New File in Project...')
            ->addItem(self::CTX_SAVE_FILE, 'Save Active File')
            ->addSeparator()
            ->addItem(self::CTX_DELETE_FILE, 'Delete Selected File', $isFile)
            ->addItem(self::CTX_DELETE_CTRL, 'Delete Selected Control', $isControl);

        return $menu->showAtCursor($hwndOwner);
    }

    /**
     * @param array<int, array<string, mixed>> $controls
     * @param array<string, mixed>|null $selected
     */
    public function rebuild(string $projectName, string $formTitle, array $controls, ?array $selected = null): void
    {
        if ($this->hwndTree === 0) {
            return;
        }

        AvisTree::clear($this->hwndTree);

        $projTitle = $this->workspace->getProjectName();
        $activeFn  = $this->workspace->getActiveFileName();

        // 1. Project Root Node
        $hProject = AvisTree::addRoot($this->hwndTree, "Project: {$projTitle}", 'project:' . $projTitle, 1);
        if ($hProject !== 0) {
            // 2. Project Folders & Files Node
            $hFilesFolder = AvisTree::addChild($this->hwndTree, $hProject, 'Project Files', 'folder:root', 1);
            if ($hFilesFolder !== 0) {
                foreach ($this->workspace->listProjectFiles() as $f) {
                    $prefix = (strcasecmp($f['path'], $this->workspace->getActiveFilePath()) === 0) ? '* ' : '';
                    $label  = $prefix . $f['name'] . ($f['folder'] !== '(root)' ? " [{$f['folder']}]" : '');
                    AvisTree::addChild($this->hwndTree, $hFilesFolder, $label, 'projfile:' . $f['path'], 0);
                }
                AvisTree::expand($this->hwndTree, $hFilesFolder, 1);
            }

            // 3. Active Designer Window Node -> Control Nodes
            $winLabel = "Window: {$activeFn} ({$formTitle})";
            $hWindow  = AvisTree::addChild($this->hwndTree, $hProject, $winLabel, 'window:' . $activeFn, 1);
            if ($hWindow !== 0) {
                foreach ($controls as $idx => $c) {
                    $name   = (string) ($c['name'] ?? ('Control' . ($idx + 1)));
                    $vbType = (string) ($c['vbType'] ?? 'Control');
                    $x      = (int) ($c['x'] ?? 0);
                    $y      = (int) ($c['y'] ?? 0);
                    $w      = (int) ($c['w'] ?? 0);
                    $h      = (int) ($c['h'] ?? 0);
                    $mark   = ($selected !== null && ($selected['name'] ?? '') === $name) ? '* ' : '';
                    $label  = "{$mark}{$name} ({$vbType}) [{$x},{$y} {$w}x{$h}]";

                    AvisTree::addChild($this->hwndTree, $hWindow, $label, 'ctrl:' . $idx, 0);
                }
                AvisTree::expand($this->hwndTree, $hWindow, 1);
            }

            AvisTree::expand($this->hwndTree, $hProject, 1);
        }

        // 4. Recent File History Root Node
        $histCount = count($this->fileHistory);
        $hHistRoot = AvisTree::addRoot($this->hwndTree, "File History ({$histCount})", 'history_root', 1);
        if ($hHistRoot !== 0) {
            foreach ($this->fileHistory as $fullPath) {
                AvisTree::addChild($this->hwndTree, $hHistRoot, basename($fullPath), 'file:' . $fullPath, 0);
            }
            AvisTree::expand($this->hwndTree, $hHistRoot, 1);
        }
    }

    private function loadHistory(): void
    {
        if (!is_file($this->historyFile)) {
            return;
        }
        $raw = @file_get_contents($this->historyFile);
        if (!is_string($raw) || $raw === '') {
            return;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $this->fileHistory = array_values(array_filter($decoded, 'is_string'));
        }
    }

    private function saveHistory(): void
    {
        $json = json_encode($this->fileHistory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            @file_put_contents($this->historyFile, $json);
        }
    }
}
