<?php
class AvisDesignerCodeTree {
    private AvisDesignerState $st;
    public int $hwnd = 0;
    private array $itemPaths = [];
    private int $lastSelected = 0;

    public function __construct(AvisDesignerState $st) {
        $this->st = $st;
    }

    public function create(int $hParent, int $x, int $y, int $w, int $h, int $id): int {
        $ffi   = $this->st->win->ffi;
        $hInst = $this->st->win->hInst;

        // 0x50000027 = WS_CHILD | WS_VISIBLE | TVS_HASBUTTONS | TVS_HASLINES | TVS_LINESATROOT | TVS_SHOWSELALWAYS
        $this->hwnd = (int)$ffi->CbordExec(
            'CreateWindowExA(0x00000200, "SysTreeView32", "", 0x50000027, ' . $x . ', ' . $y . ', ' . $w . ', ' . $h . ', ' . $hParent . ', ' . $id . ', ' . $hInst . ', 0)'
        );

        if ($this->hwnd > 0) {
            if ($this->st->hUiFont > 0) {
                $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 0x0030, ' . $this->st->hUiFont . ', 1)');
            }
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4381, 0, 1577236)');
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4382, 0, 11132920)');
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
        $this->itemPaths    = [];
        $this->lastSelected = 0;
    }

    public function refresh(string $projectDir, string $formName, string $activeFilePath = ''): void {
        if ($this->hwnd <= 0) return;
        $ffi = $this->st->win->ffi;

        $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4353, 0, -65536)');
        $this->itemPaths    = [];
        $this->lastSelected = 0;

        $dir         = rtrim($projectDir, '\\/');
        $projectsDir = dirname($dir);

        // 1. TOP ROOT NODE: Projects + "+ New Project"
        $hProjectsRoot = $this->insertNode(0, 'Projects', '');
        $this->insertNode($hProjectsRoot, '[+ New Project]', 'ACTION:NEW_PROJECT');

        if (is_dir($projectsDir)) {
            $folders = scandir($projectsDir) ?: [];
            sort($folders);
            foreach ($folders as $folder) {
                if ($folder === '.' || $folder === '..') continue;
                if (!is_dir($projectsDir . '\\' . $folder)) continue;

                $label = (strcasecmp($folder, $formName) === 0) ? "{$folder} *" : $folder;
                $this->insertNode($hProjectsRoot, $label, 'PROJECT:' . $folder);
            }
        }
        $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hProjectsRoot . ')');

        // 2. SECOND ROOT NODE: Active project + "+ New Folder" + Recursive folders/files
        $hRootNode = $this->insertNode(0, $formName, 'DIR:' . $dir);
        $this->insertNode($hRootNode, '[+ New Folder]', 'ACTION:NEW_FOLDER:' . $dir);

        $hSelNode = $this->populateDirRecursive($hRootNode, $dir, $activeFilePath);
        $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hRootNode . ')');

        if ($hSelNode > 0) {
            $this->lastSelected = $hSelNode;
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4363, 9, ' . $hSelNode . ')');
        }
    }

    private function populateDirRecursive(int $hParent, string $dirPath, string $activeFilePath): int {
        if (!is_dir($dirPath)) return 0;
        $ffi      = $this->st->win->ffi;
        $entries  = scandir($dirPath) ?: [];
        $subDirs  = [];
        $files    = [];
        $hSelNode = 0;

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

        // Folders first
        foreach ($subDirs as $sub) {
            $fullSub = $dirPath . '\\' . $sub;
            $hDir    = $this->insertNode($hParent, "[{$sub}]", 'DIR:' . $fullSub);
            $found   = $this->populateDirRecursive($hDir, $fullSub, $activeFilePath);
            if ($found > 0) {
                $hSelNode = $found;
            }
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hDir . ')');
        }

        // Files second
        foreach ($files as $file) {
            $real  = realpath($dirPath . '\\' . $file) ?: ($dirPath . '\\' . $file);
            $hItem = $this->insertNode($hParent, $file, $real);
            if ($activeFilePath !== '' && strcasecmp($real, $activeFilePath) === 0) {
                $hSelNode = $hItem;
            }
        }

        return $hSelNode;
    }

    private function insertNode(int $hParent, string $label, string $tagPath): int {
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
        if ($hItem > 0 && $tagPath !== '') {
            $this->itemPaths[$hItem] = $tagPath;
        }
        return $hItem;
    }

    public function pollSelection(): string {
        if ($this->hwnd <= 0) return '';
        $ffi = $this->st->win->ffi;

        $sel = (int)$ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4362, 9, 0)');
        if ($sel > 0 && $sel !== $this->lastSelected) {
            $this->lastSelected = $sel;
            return $this->itemPaths[$sel] ?? '';
        }
        return '';
    }
}
