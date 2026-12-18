<?php
class AvisDesignerMainTree {
    private AvisDesignerState $st;
    private AvisDesignerCanvas $canvas;
    private AvisDesignerIO $io;
    private AvisDesignerCodeWin $codeWin;

    private array $itemPaths = [];
    private int $lastSelected = 0;
    private string $selectedTag = '';
    private bool $wasLmbDown = false;
    private float $lastClickTime = 0.0;
    private int $lastClickItem = 0;

    public function __construct(
        AvisDesignerState $st,
        AvisDesignerCanvas $canvas,
        AvisDesignerIO $io,
        AvisDesignerCodeWin $codeWin
    ) {
        $this->st      = $st;
        $this->canvas  = $canvas;
        $this->io      = $io;
        $this->codeWin = $codeWin;
    }

    public function style(): void {
        $hTree = $this->st->ctrls->get('projectTree');
        if ($hTree <= 0) return;
        $ffi = $this->st->win->ffi;

        // Add TVS_DISABLEDRAGDROP (0x0010) so WM_LBUTTONDOWN doesn't swallow odd clicks in DragDetect()
        $curStyle = (int)$ffi->CbordExec('GetWindowLongPtrA(' . $hTree . ', -16)');
        $ffi->CbordExec('SetWindowLongPtrA(' . $hTree . ', -16, ' . ($curStyle | 0x0010) . ')');

        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4381, 0, 1577236)');
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4382, 0, 11132920)');
    }


    public function getSelectedTag(): string {
        return $this->selectedTag;
    }

    public function refresh(): void {
        $hTree = $this->st->ctrls->get('projectTree');
        if ($hTree <= 0) return;
        $ffi = $this->st->win->ffi;

        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4353, 0, -65536)');
        $this->itemPaths     = [];
        $this->lastSelected  = 0;
        $this->selectedTag   = '';
        $this->lastClickItem = 0;

        $dir         = rtrim($this->st->projectDir, '\\/');
        $projectsDir = dirname($dir);

        // 1. TOP ROOT NODE: Projects + [+ New Project]
        $hProjectsRoot = $this->insertNode($hTree, 0, 'Projects', '');
        $this->insertNode($hTree, $hProjectsRoot, '[+ New Project]', 'ACTION:NEW_PROJECT');

        if (is_dir($projectsDir)) {
            $projFolders = scandir($projectsDir) ?: [];
            sort($projFolders);
            foreach ($projFolders as $folder) {
                if ($folder === '.' || $folder === '..') continue;
                if (!is_dir($projectsDir . '\\' . $folder)) continue;

                $label = (strcasecmp($folder, $this->st->formName) === 0)
                    ? "{$folder} *"
                    : $folder;
                $this->insertNode($hTree, $hProjectsRoot, $label, 'PROJECT:' . $folder);
            }
        }
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4354, 2, ' . $hProjectsRoot . ')');

        // 2. SECOND ROOT NODE: Active project + [+ New Folder] + Recursive subfolders/files
        $hRootNode = $this->insertNode($hTree, 0, $this->st->formName, '');
        $this->insertNode($hTree, $hRootNode, '[+ New Folder]', 'ACTION:NEW_FOLDER:' . $dir);

        $this->populateDirRecursive($hTree, $hRootNode, $dir);
        $ffi->CbordExec('SendMessageA(' . $hTree . ', 4354, 2, ' . $hRootNode . ')');
    }

    private function populateDirRecursive(int $hTree, int $hParent, string $dirPath): void {
        if (!is_dir($dirPath)) return;
        $ffi     = $this->st->win->ffi;
        $entries = scandir($dirPath) ?: [];
        $subDirs = [];
        $files   = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $full = $dirPath . '\\' . $entry;
            if (is_dir($full)) {
                $subDirs[] = $entry;
            } elseif (is_file($full)) {
                $files[] = $entry;
            }
        }
        sort($subDirs);
        sort($files);

        foreach ($subDirs as $sub) {
            $fullSub = $dirPath . '\\' . $sub;
            $hDir    = $this->insertNode($hTree, $hParent, "[{$sub}]", 'DIR:' . $fullSub);
            $this->populateDirRecursive($hTree, $hDir, $fullSub);
            $ffi->CbordExec('SendMessageA(' . $hTree . ', 4354, 2, ' . $hDir . ')');
        }

        foreach ($files as $file) {
            $real = realpath($dirPath . '\\' . $file) ?: ($dirPath . '\\' . $file);
            $this->insertNode($hTree, $hParent, $file, $real);
        }
    }

    private function insertNode(int $hTree, int $hParent, string $label, string $fullPath): int {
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

        $hItem = (int)$ffi->CbordExec('SendMessageA(' . $hTree . ', 4352, 0, ' . $tvisPtr . ')');
        if ($hItem > 0 && $fullPath !== '') {
            $this->itemPaths[$hItem] = $fullPath;
        }
        return $hItem;
    }

    public function poll(): void {
        $hTree = $this->st->ctrls->get('projectTree');
        if ($hTree <= 0) return;
        $ffi = $this->st->win->ffi;

        // 1. Track single-click highlight from SysTreeView32
        $sel = (int)$ffi->CbordExec('SendMessageA(' . $hTree . ', 4362, 9, 0)');
        if ($sel > 0 && $sel !== $this->lastSelected) {
            $this->lastSelected = $sel;
            $this->selectedTag  = $this->itemPaths[$sel] ?? '';

            if ($this->selectedTag !== '') {
                $label = str_starts_with($this->selectedTag, 'DIR:')
                    ? substr($this->selectedTag, 4)
                    : $this->selectedTag;
                $this->st->setStatus("Selected: " . basename($label) . " (Double-click to open or click Delete File)");
            }
        }

        // 2. Detect mouse-RELEASE inside projectTree (SysTreeView32 has already updated $sel!)
        $lmbDown      = (((int)$ffi->CbordExec('GetAsyncKeyState(1)') & 0x8000) !== 0);
        $justReleased = (!$lmbDown && $this->wasLmbDown);
        $this->wasLmbDown = $lmbDown;

        if (!$justReleased || $sel <= 0) return;

        // Check cursor is inside projectTree window rect
        $pt    = $ffi->new('int32_t[2]');
        $ptPtr = (int)$ffi->cast('intptr_t', FFI::addr($pt))->cdata;
        $ffi->CbordExec("GetCursorPos($ptPtr)");

        $rc    = $ffi->new('int32_t[4]');
        $rcPtr = (int)$ffi->cast('intptr_t', FFI::addr($rc))->cdata;
        $ffi->CbordExec("GetWindowRect($hTree, $rcPtr)");

        if ($pt[0] < $rc[0] || $pt[0] > $rc[2] || $pt[1] < $rc[1] || $pt[1] > $rc[3]) {
            return;
        }

        $now = microtime(true);
        if ($sel === $this->lastClickItem && ($now - $this->lastClickTime) <= 0.50) {
            $this->lastClickItem = 0;
            $this->lastClickTime = 0.0;
            $this->activateTag($this->selectedTag);
        } else {
            $this->lastClickItem = $sel;
            $this->lastClickTime = $now;
        }
    }




    private function activateTag(string $picked): void {
        if ($picked === '') return;

        if ($picked === 'ACTION:NEW_PROJECT') {
            $name = $this->codeWin->promptName('New Project Name', 'App_' . date('His'));
            if ($name !== '') {
                $this->switchProject($name);
            }
        } elseif (str_starts_with($picked, 'ACTION:NEW_FOLDER:')) {
            $baseDir = substr($picked, 18);
            $name    = $this->codeWin->promptName('New Folder Name', 'assets');
            if ($name !== '') {
                $newPath = rtrim($baseDir, '\\/') . '\\' . $name;
                if (!is_dir($newPath)) {
                    @mkdir($newPath, 0777, true);
                }
                if ($this->st->rootFfi !== null) {
                    $this->st->rootFfi->AvisRoot_EnsureDirW($this->st->toWide($newPath));
                }
                $this->refresh();
                $this->st->setStatus("Created folder -> {$name}");
            }
        } elseif (str_starts_with($picked, 'PROJECT:')) {
            $targetProj = substr($picked, 8);
            if ($targetProj !== '' && strcasecmp($targetProj, $this->st->formName) !== 0) {
                $this->switchProject($targetProj);
            }
        } elseif (file_exists($picked) && is_file($picked)) {
            $this->codeWin->openFile($picked);
        }
    }

    public function deleteSelectedItem(): bool {
        $tag = $this->selectedTag;
        if ($tag === '' || str_starts_with($tag, 'ACTION:') || str_starts_with($tag, 'PROJECT:')) {
            return false;
        }

        // Delete a selected subfolder ([assets], [mods], etc.)
        if (str_starts_with($tag, 'DIR:')) {
            $dirPath = substr($tag, 4);
            if (!is_dir($dirPath)) return false;

            $name    = basename($dirPath);
            $confirm = (int)$this->st->win->ffi->CbordExec(
                'MessageBoxA(' . $this->st->win->hwnd . ', "Delete folder [' . addslashes($name) . '] and all files inside it?", "Confirm Delete Folder", 36)'
            );
            if ($confirm === 6) {
                $this->removeDirTree($dirPath);
                $this->refresh();
                $this->st->setStatus("Deleted folder -> {$name}");
            }
            return true;
        }

        // Delete a selected file
        if (file_exists($tag) && is_file($tag)) {
            $name    = basename($tag);
            $confirm = (int)$this->st->win->ffi->CbordExec(
                'MessageBoxA(' . $this->st->win->hwnd . ', "Delete file ' . addslashes($name) . '?", "Confirm Delete File", 36)'
            );
            if ($confirm === 6) {
                @unlink($tag);
                $this->refresh();
                $this->st->setStatus("Deleted file -> {$name}");
            }
            return true;
        }

        return false;
    }
    private function removeDirTree(string $dirPath): void {
        if (!is_dir($dirPath)) return;
        foreach (scandir($dirPath) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $full = $dirPath . '\\' . $entry;
            if (is_dir($full)) {
                $this->removeDirTree($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dirPath);
    }

    public function switchProject(string $projectName): void {
        $cleanName = preg_replace('/\.avis$/i', '', trim($projectName));
        $this->st->setCtrlText('txtProjectDir', $cleanName . '.avis');
        $this->codeWin->syncProjectFolder();
        $this->st->regSet('LastProject', $cleanName);

        foreach (array_reverse($this->st->controlIds) as $cid) {
            $this->st->selectedId = $cid;
            $this->canvas->deleteSelected();
        }
        $this->st->selectedId = 0;
        $this->st->setCtrlText('propName', '');
        $this->st->setCtrlText('propText', '');

        $this->io->loadDesign();
        $this->refresh();
        $this->st->setStatus("Switched project -> {$cleanName}.avis");
    }
}


