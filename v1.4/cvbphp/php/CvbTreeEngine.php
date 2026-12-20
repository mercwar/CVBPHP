<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTreeBuilder.php';

class CvbTreeEngine extends CvbTreeBuilder
{
    public const CMD_OPEN       = 3101;
    public const CMD_NEW_FILE   = 3102;
    public const CMD_NEW_FOLDER = 3103;
    public const CMD_RENAME     = 3104;
    public const CMD_DELETE     = 3105;
    public const CMD_COPY_PATH  = 3106;
    public const CMD_REFRESH    = 3107;

    private CvbWin32Bridge $bridge;
    private string $treeDll;
    public string $panelKey;
    public string $title;
    public int $hwndHeader = 0;
    public int $hTree = 0;
    public int $ctrlId = 0;
    public bool $attached = true;

    /** @var array<int, CvbTreeNode> */
    public array $itemMap = array();

    public ?CvbTreeNode $rootNode = null;

    public function __construct(CvbWin32Bridge $bridge, string $panelKey, string $title, string $treeDll = 'avis_tree.dll')
    {
        $this->bridge   = $bridge;
        $this->panelKey = $panelKey;
        $this->title    = $title;
        $this->treeDll  = $treeDll;
    }

    public function create(int $hwndParent, int $ctrlId, int $darkTheme = 1): void
    {
        $this->ctrlId = $ctrlId;
        $hInst        = $this->bridge->callWin32('kernel32.dll', 'GetModuleHandleA', array(0));

        $this->hwndHeader = $this->bridge->callWin32('user32.dll', 'CreateWindowExA', array(
            0,
            'STATIC',
            ' ' . $this->title,
            CvbWin32Bridge::WS_CHILD | CvbWin32Bridge::WS_VISIBLE | CvbWin32Bridge::WS_BORDER | CvbWin32Bridge::SS_NOTIFY,
            0,
            0,
            285,
            22,
            $hwndParent,
            $ctrlId + 50,
            $hInst,
            0,
        ));

        // AVIS_TREE_API void* AvisTree_CreateA(void* hParent, int ctrlId, int x, int y, int w, int h, int darkTheme)
        $this->hTree = (int) $this->bridge->callRedist($this->treeDll, 'AvisTree_CreateA', array(
            $hwndParent,
            $ctrlId,
            0,
            22,
            285,
            180,
            $darkTheme,
        ));
    }

    public function setBounds(int $x, int $y, int $w, int $h, bool $visible): void
    {
        $this->attached = $visible;
        $showCmd        = $visible ? 5 : 0; // SW_SHOW : SW_HIDE

        if ($this->hwndHeader !== 0) {
            $this->bridge->callWin32('user32.dll', 'ShowWindow', array($this->hwndHeader, $showCmd));
            if ($visible) {
                $this->bridge->callWin32('user32.dll', 'MoveWindow', array($this->hwndHeader, $x, $y, $w, 22, 1));
            }
        }

        if ($this->hTree !== 0) {
            $this->bridge->callWin32('user32.dll', 'ShowWindow', array($this->hTree, $showCmd));
            if ($visible) {
                $treeH = max(24, $h - 22);
                // AVIS_TREE_API int AvisTree_Resize(void* hTree, int x, int y, int w, int h)
                $this->bridge->callRedist($this->treeDll, 'AvisTree_Resize', array(
                    $this->hTree,
                    $x,
                    $y + 22,
                    $w,
                    $treeH,
                ));
            }
        }
    }

    public function renderNodeTree(CvbTreeNode $root): void
    {
        $this->rootNode = $root;
        $this->itemMap  = array();

        if ($this->hTree === 0) {
            return;
        }

        // AVIS_TREE_API void AvisTree_Clear(void* hTree)
        $this->bridge->callRedist($this->treeDll, 'AvisTree_Clear', array($this->hTree));
        $this->insertRecursive($root, 0);
    }

    private function insertRecursive(CvbTreeNode $node, int $hParentItem): void
    {
        $isFolder = in_array(
            $node->kind,
            array(CvbTreeNode::KIND_ROOT, CvbTreeNode::KIND_FOLDER, CvbTreeNode::KIND_PROJECT),
            true
        ) ? 1 : 0;

        $tagPath = ($node->filePath !== '')
            ? ($node->filePath . ($node->line > 0 ? (':' . $node->line) : ''))
            : $node->id;

        // AVIS_TREE_API void* AvisTree_AddNodeA(void* hTree, void* hParentItem, const char* utf8Label, const char* utf8TagPath, int isFolder)
        $hItem = (int) $this->bridge->callRedist($this->treeDll, 'AvisTree_AddNodeA', array(
            $this->hTree,
            $hParentItem,
            $node->label,
            $tagPath,
            $isFolder,
        ));

        $node->hTreeItem = $hItem;
        if ($hItem !== 0) {
            $this->itemMap[$hItem] = $node;
        }

        foreach ($node->children as $child) {
            $this->insertRecursive($child, $hItem);
        }

        if ($node->expanded && $hItem !== 0) {
            // AVIS_TREE_API void AvisTree_Expand(void* hTree, void* hItem, int expand)
            $this->bridge->callRedist($this->treeDll, 'AvisTree_Expand', array($this->hTree, $hItem, 1));
        }
    }

    public function getSelectedNode(): ?CvbTreeNode
    {
        if ($this->hTree === 0) {
            return null;
        }

        // AVIS_TREE_API void* AvisTree_GetSelectedItem(void* hTree)
        $hSel = (int) $this->bridge->callRedist($this->treeDll, 'AvisTree_GetSelectedItem', array($this->hTree));
        if ($hSel !== 0 && isset($this->itemMap[$hSel])) {
            return $this->itemMap[$hSel];
        }

        return null;
    }

    public function getSelectedTagPath(): string
    {
        if ($this->hTree === 0) {
            return '';
        }

        $hSel = (int) $this->bridge->callRedist($this->treeDll, 'AvisTree_GetSelectedItem', array($this->hTree));
        if ($hSel === 0) {
            return '';
        }

        $maxBytes = 1024;
        $bufPtr   = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($maxBytes));
        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($bufPtr, $maxBytes));

        // AVIS_TREE_API int AvisTree_GetItemTagA(void* hTree, void* hItem, char* outUtf8Buf, int maxBytes)
        $written = (int) $this->bridge->callRedist($this->treeDll, 'AvisTree_GetItemTagA', array(
            $this->hTree,
            $hSel,
            $bufPtr,
            $maxBytes,
        ));

        $tag = '';
        if ($written > 0) {
            for ($i = 0; $i < $written; $i += 4) {
                $word = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($bufPtr, $i));
                for ($b = 0; $b < 4 && ($i + $b) < $written; $b++) {
                    $byte = ($word >> ($b * 8)) & 0xFF;
                    if ($byte === 0) {
                        break 2;
                    }
                    $tag .= chr($byte);
                }
            }
        }

        $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($bufPtr));
        return $tag;
    }

    public function destroy(): void
    {
        if ($this->hTree !== 0) {
            $this->bridge->callRedist($this->treeDll, 'AvisTree_Destroy', array($this->hTree));
            $this->hTree = 0;
        }
    }
}
