<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbContextMenu.php';
require_once __DIR__ . '\\CvbWin32TreeView.php';
require_once __DIR__ . '\\CvbProjectWorkspace.php';

/**
 * CVBPHP v1.4 — Right-Dock VB6 Project & Form Hierarchy TreeView (Pure SysTreeView32 + Expanded Context Menu)
 * Location: programs\ide\CvbDesignerTreeDock.php
 */
final class CvbDesignerTreeDock
{
    public const TREE_DESIGNER_CTRLS  = 401;

    // Existing Context Menu Command IDs
    public const CTX_CREATE_PROJECT   = 4501;
    public const CTX_NEW_FILE         = 4502;
    public const CTX_SAVE_FILE        = 4503;
    public const CTX_OPEN_FILE        = 4504;
    public const CTX_DELETE_FILE      = 4505;
    public const CTX_VIEW_CODE        = 4506;
    public const CTX_VIEW_DESIGN      = 4507;
    public const CTX_DUPLICATE_CTRL   = 4508;
    public const CTX_DELETE_CTRL      = 4509;
    public const CTX_CLEAR_HISTORY    = 4510;

    // Appended Context Menu Command IDs
    public const CTX_ADD_EVENT_STUB   = 4511;
    public const CTX_SNAP_CTRL_GRID   = 4512;
    public const CTX_ADD_BTN_QUICK    = 4513;
    public const CTX_ADD_TXT_QUICK    = 4514;
    public const CTX_ADD_LBL_QUICK    = 4515;
    public const CTX_REFRESH_PROJECT  = 4516;
    public const CTX_RUN_PROJECT      = 4517;

    private const MAX_FILE_HISTORY    = 20;

    public int $hwndTree = 0;
    public CvbProjectWorkspace $workspace;

    private CvbWin32TreeView $tree;

    /** @var string[] */
    private array $fileHistory = array();
    private string $historyFile;

    public function __construct(?string $rootDir = null)
    {
        $base            = $rootDir ?? dirname(__DIR__, 2);
        $this->tree      = new CvbWin32TreeView();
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
        $this->hwndTree = $this->tree->create($hwndFrame, self::TREE_DESIGNER_CTRLS, $x, $y, $w, $h);
        AvisTracker::bind('TREE_DESIGNER_CTRLS', $this->hwndTree);
        return $this->hwndTree;
    }

    public function resize(int $x, int $y, int $w, int $h): void
    {
        if ($this->hwndTree !== 0) {
            $this->tree->setBounds($x, $y, $w, $h);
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

    public function clearHistory(): void
    {
        $this->fileHistory = array();
        $this->saveHistory();
    }

    public function getSelectedTag(): string
    {
        return $this->tree->getSelectedTag();
    }

    /**
     * Context menu preserving all existing actions and appending VB6 designer & project actions.
     */
    public function showContextMenu(int $hwndOwner): int
    {
        $this->tree->selectItemAtCursor();
        $tag  = $this->getSelectedTag();
        $menu = CvbContextMenu::create();

        if (str_starts_with($tag, 'ctrl:')) {
            $menu->addItem(self::CTX_VIEW_CODE, 'View Event Code (VB6)')
                 ->addItem(self::CTX_VIEW_DESIGN, 'Focus Control in Designer')
                 ->addSeparator()
                 ->addItem(self::CTX_DUPLICATE_CTRL, 'Duplicate Control')
                 ->addItem(self::CTX_DELETE_CTRL, 'Delete Control')
                 ->addSeparator()
                 ->addItem(self::CTX_ADD_EVENT_STUB, 'Generate Event Stub')
                 ->addItem(self::CTX_SNAP_CTRL_GRID, 'Snap Control to 8px Grid');
        } elseif (str_starts_with($tag, 'window:')) {
            $menu->addItem(self::CTX_VIEW_DESIGN, 'View Form Object')
                 ->addItem(self::CTX_VIEW_CODE, 'View Form Code')
                 ->addSeparator()
                 ->addItem(self::CTX_SAVE_FILE, 'Save Form')
                 ->addSeparator()
                 ->addItem(self::CTX_ADD_BTN_QUICK, 'Add CommandButton')
                 ->addItem(self::CTX_ADD_TXT_QUICK, 'Add TextBox')
                 ->addItem(self::CTX_ADD_LBL_QUICK, 'Add Label')
                 ->addSeparator()
                 ->addItem(self::CTX_RUN_PROJECT, 'Run Project (F5)');
        } elseif (str_starts_with($tag, 'projfile:') || str_starts_with($tag, 'file:')) {
            $isManifest = str_ends_with(strtolower($tag), 'project.json');
            $menu->addItem(self::CTX_OPEN_FILE, 'Open in Editor & Designer')
                 ->addItem(self::CTX_SAVE_FILE, 'Save Active File')
                 ->addSeparator()
                 ->addItem(self::CTX_NEW_FILE, 'New File in Project...')
                 ->addItem(self::CTX_DELETE_FILE, 'Delete File', !$isManifest)
                 ->addSeparator()
                 ->addItem(self::CTX_REFRESH_PROJECT, 'Refresh Project Tree')
                 ->addItem(self::CTX_RUN_PROJECT, 'Run Project (F5)');
        } elseif ($tag === 'history_root') {
            $menu->addItem(self::CTX_CLEAR_HISTORY, 'Clear File History', !empty($this->fileHistory))
                 ->addSeparator()
                 ->addItem(self::CTX_REFRESH_PROJECT, 'Refresh Project Tree');
        } else {
            // Project root or empty area
            $menu->addItem(self::CTX_CREATE_PROJECT, 'Create New Project...')
                 ->addItem(self::CTX_NEW_FILE, 'Add New Form / Module...')
                 ->addItem(self::CTX_SAVE_FILE, 'Save Active File')
                 ->addSeparator()
                 ->addItem(self::CTX_REFRESH_PROJECT, 'Refresh Project Tree')
                 ->addItem(self::CTX_RUN_PROJECT, 'Run Project (F5)');
        }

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

        $this->tree->clear();

        $projTitle = $this->workspace->getProjectName();
        $activeFn  = $this->workspace->getActiveFileName();

        // 1. Project Root Node
        $hProject = $this->tree->insertNode(0, "Project: {$projTitle}", 'project:' . $projTitle);
        if ($hProject !== 0) {
            // 2. Project Folders & Files Node
            $hFilesFolder = $this->tree->insertNode($hProject, 'Project Files', 'folder:root');
            if ($hFilesFolder !== 0) {
                foreach ($this->workspace->listProjectFiles() as $f) {
                    $prefix = (strcasecmp($f['path'], $this->workspace->getActiveFilePath()) === 0) ? '* ' : '';
                    $label  = $prefix . $f['name'] . ($f['folder'] !== '(root)' ? " [{$f['folder']}]" : '');
                    $this->tree->insertNode($hFilesFolder, $label, 'projfile:' . $f['path']);
                }
                $this->tree->expand($hFilesFolder);
            }

            // 3. Active Designer Form Node -> Control Nodes
            $ctrlCount = count($controls);
            $winLabel  = "Form: {$activeFn} ({$ctrlCount} controls)";
            $hWindow   = $this->tree->insertNode($hProject, $winLabel, 'window:' . $activeFn);
            if ($hWindow !== 0) {
                foreach ($controls as $idx => $c) {
                    $name   = (string) ($c['name'] ?? ('Control' . ($idx + 1)));
                    $vbType = (string) ($c['vbType'] ?? 'Control');
                    $x      = (int) ($c['x'] ?? 0);
                    $y      = (int) ($c['y'] ?? 0);
                    $w      = (int) ($c['w'] ?? 0);
                    $h      = (int) ($c['h'] ?? 0);
                    $mark   = ($selected !== null && ($selected['name'] ?? '') === $name) ? '> ' : '';
                    $label  = "{$mark}{$name} ({$vbType}) [{$x},{$y} {$w}x{$h}]";

                    $this->tree->insertNode($hWindow, $label, 'ctrl:' . $idx);
                }
                $this->tree->expand($hWindow);
            }

            $this->tree->expand($hProject);
        }

        // 4. Recent File History Root Node
        $histCount = count($this->fileHistory);
        $hHistRoot = $this->tree->insertNode(0, "Recent History ({$histCount})", 'history_root');
        if ($hHistRoot !== 0) {
            foreach ($this->fileHistory as $fullPath) {
                $this->tree->insertNode($hHistRoot, basename($fullPath), 'file:' . $fullPath);
            }
            $this->tree->expand($hHistRoot);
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
