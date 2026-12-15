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
        $this->itemPaths    = [];
        $this->lastSelected = 0;
    }

    public function refresh(string $projectDir, string $formName, string $activeFilePath = ''): void {
        if ($this->hwnd <= 0) return;
        $ffi = $this->st->win->ffi;

        // Clear all nodes (TVM_DELETEITEM = 4353, TVI_ROOT = -65536)
        $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4353, 0, -65536)');
        $this->itemPaths    = [];
        $this->lastSelected = 0;

        $dir         = rtrim($projectDir, '\\/');
        $projectsDir = dirname($dir);

        // 1. TOP ROOT NODE: All projects in ...\designer\projects
        $hProjectsRoot = $this->insertNode(0, 'Projects', '');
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

        // 2. SECOND ROOT NODE: Active project files & mods
        $hRootNode = $this->insertNode(0, $formName, '');
        $hSelNode  = 0;

        $topFiles = glob($dir . '\\*.*') ?: [];
        sort($topFiles);
        foreach ($topFiles as $f) {
            if (!is_file($f)) continue;
            $real  = realpath($f) ?: $f;
            $hItem = $this->insertNode($hRootNode, basename($real), $real);
            if ($activeFilePath !== '' && strcasecmp($real, $activeFilePath) === 0) {
                $hSelNode = $hItem;
            }
        }

        $modsDir = $dir . '\\mods';
        if (is_dir($modsDir)) {
            $hModsNode = $this->insertNode($hRootNode, 'mods', '');
            $modFiles  = glob($modsDir . '\\*.php') ?: [];
            sort($modFiles);
            foreach ($modFiles as $mf) {
                if (!is_file($mf)) continue;
                $real  = realpath($mf) ?: $mf;
                $hItem = $this->insertNode($hModsNode, basename($real), $real);
                if ($activeFilePath !== '' && strcasecmp($real, $activeFilePath) === 0) {
                    $hSelNode = $hItem;
                }
            }
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hModsNode . ')');
        }

        $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4354, 2, ' . $hRootNode . ')');

        if ($hSelNode > 0) {
            $this->lastSelected = $hSelNode;
            $ffi->CbordExec('SendMessageA(' . $this->hwnd . ', 4363, 9, ' . $hSelNode . ')'); // TVM_SELECTITEM
        }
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
