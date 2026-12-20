<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTreeEngine.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTreeBuilder.php';

class CvbTabDockSidebar
{
    public const BS_AUTOCHECKBOX = 0x0003;
    public const BS_PUSHLIKE     = 0x1000;
    public const BM_GETCHECK     = 0x00F0;
    public const BM_SETCHECK     = 0x00F1;
    public const BST_UNCHECKED   = 0x0000;
    public const BST_CHECKED     = 0x0001;

    private CvbWin32Bridge $bridge;
    public int $hwndParent = 0;
    public int $hTab = 0;
    public int $tabCtrlId = 7100;
    public int $tabBarHeight = 28;
    public int $sidebarWidth = 290;
    public int $activeMask = 0x0F;

    /** @var array<int, int> */
    public array $tabButtons = array();

    /** @var array<int, string> */
    public array $tabLabels = array('Proj', 'Drive', 'Props', 'Tools');

    /** @var array<int, string> */
    public array $activeEmojis = array('📂', '🌲', '⚙️', '🧰');

    /** @var array<int, string> */
    public array $inactiveEmojis = array('📁', '🗄️', '🔧', '📦');

    /** @var array<int, CvbTreeEngine> */
    public array $panels = array();

    public function __construct(CvbWin32Bridge $bridge, string $treeDll = 'avis_tree.dll')
    {
        $this->bridge = $bridge;
        $this->panels = array(
            new CvbTreeEngine($bridge, 'project',    'Project Explorer + CTags', $treeDll, 7111, 7121),
            new CvbTreeEngine($bridge, 'drive',      'CVBPHP Repo Drive Tree',   $treeDll, 7112, 7122),
            new CvbTreeEngine($bridge, 'properties', 'Properties Window (VB6)',  $treeDll, 7113, 7123),
            new CvbTreeEngine($bridge, 'toolbox',    'Toolbox [Controls]',       $treeDll, 7114, 7124),
        );
    }

    public function mount(int $hwndParent, int $frameW, int $frameH, ?object $initialTargetForm = null): void
    {
        $this->hwndParent = $hwndParent;
        $this->tabButtons = array();

        $hFont = (int) $this->bridge->callWin32('gdi32.dll', 'GetStockObject', array(17)); // DEFAULT_GUI_FONT
        // BS_AUTOCHECKBOX | BS_PUSHLIKE makes each tab visibly stay depressed when active
        $btnStyle = CvbWin32Bridge::WS_CHILD
            | CvbWin32Bridge::WS_VISIBLE
            | CvbWin32Bridge::WS_CLIPSIBLINGS
            | self::BS_AUTOCHECKBOX
            | self::BS_PUSHLIKE;

        $sbW    = (int) ($this->sidebarWidth ?? 290);
        $panelX = max(0, $frameW - $sbW);
        $tabW   = (int) floor($sbW / 4);
        $tabH   = (int) ($this->tabBarHeight ?? 28);

        $clsW = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8ToWideAlloc', array('BUTTON'));

        foreach ($this->tabLabels as $idx => $label) {
            $ctrlId   = 7101 + $idx;
            $bx       = $panelX + ($idx * $tabW);
            $bw       = ($idx === 3) ? ($sbW - ($tabW * 3)) : $tabW;
            $initText = ($this->activeEmojis[$idx] ?? '📂') . ' ' . $label;
            $txtW     = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8ToWideAlloc', array($initText));

            $hBtn = (int) $this->bridge->callWin32('user32.dll', 'CreateWindowExW', array(
                0,
                $clsW,
                $txtW,
                $btnStyle,
                $bx,
                0,
                $bw,
                $tabH,
                $hwndParent,
                $ctrlId,
                0,
                0,
            ));

            if ($txtW !== 0) {
                $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($txtW));
            }

            if ($hBtn !== 0) {
                if ($hFont !== 0) {
                    $this->bridge->callWin32('user32.dll', 'SendMessageA', array($hBtn, 0x0030, $hFont, 1));
                }
                if (class_exists('CvbDarkTheme')) {
                    CvbDarkTheme::applyDarkExplorerTheme($this->bridge, $hBtn);
                }
                $this->tabButtons[$idx] = $hBtn;
            }
        }

        if ($clsW !== 0) {
            $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($clsW));
        }

        $this->hTab = $this->tabButtons[0] ?? 0;

        foreach ($this->panels as $panel) {
            $panel->create($hwndParent, 0, 0, 240, 140);
        }

        $this->hydrateAllTrees($hwndParent, $initialTargetForm);
        $this->layout($frameW, $frameH);
    }

    public function hydrateAllTrees(int $hwndParent, ?object $targetForm = null): void
    {
        $cvbphpDir = dirname(__DIR__);
        $repoRoot  = dirname($cvbphpDir);

        $this->panels[0]->renderNodeTree(CvbTreeBuilder::buildProjectCtagsTree($cvbphpDir));
        $this->panels[1]->renderNodeTree(CvbTreeBuilder::buildRepoDriveTree($repoRoot, 2));

        $propsTarget = $targetForm ?? (object) array(
            'name'       => 'MDIForm',
            'iniPath'    => $cvbphpDir . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'IDE' . DIRECTORY_SEPARATOR . 'MDIForm.ini',
            'properties' => array('Caption' => 'CVBPHP v1.4 - Visual Studio MDI', 'BackColor' => 1973790, 'ForeColor' => 16777215, 'ClientWidth' => 1350, 'ClientHeight' => 710, 'DarkMode' => 1),
            'controls'   => array(),
            'cookieData' => array(),
        );
        $this->panels[2]->renderNodeTree(CvbTreeBuilder::buildPropertiesTree($propsTarget));

        $this->panels[3]->renderNodeTree(CvbTreeBuilder::buildToolboxTree());
    }

    public function refreshPropertiesForForm(object $targetForm): void
    {
        $this->panels[2]->renderNodeTree(CvbTreeBuilder::buildPropertiesTree($targetForm));
    }

    public function isTabButtonHwnd(int $hwnd): bool
    {
        return $hwnd !== 0 && in_array($hwnd, $this->tabButtons, true);
    }

    public function toggleFromButtonHwnd(int $hwnd, int $frameW, int $frameH): bool
    {
        $idx = array_search($hwnd, $this->tabButtons, true);
        if ($idx === false) {
            return false;
        }
        $this->toggleBit((int) $idx, $frameW, $frameH);
        return true;
    }

    public function toggleFromCursor(int $screenX, int $screenY, int $frameW, int $frameH): bool
    {
        if (empty($this->tabButtons) || $this->hwndParent === 0) {
            return false;
        }

        $packedPt = ($screenX & 0xFFFF) | (($screenY & 0xFFFF) << 16);
        $hAtPt    = (int) $this->bridge->callWin32('user32.dll', 'WindowFromPoint', array($packedPt));

        return $this->toggleFromButtonHwnd($hAtPt, $frameW, $frameH);
    }

    public function toggleBit(int $bitIndex, int $frameW, int $frameH): void
    {
        if ($bitIndex < 0 || $bitIndex > 3) {
            return;
        }
        $this->activeMask ^= (1 << $bitIndex);
        $this->layout($frameW, $frameH);
    }

    public function setMask(int $mask, int $frameW, int $frameH): void
    {
        $this->activeMask = ($mask & 0x0F);
        $this->layout($frameW, $frameH);
    }

    public function layout(int $frameW, int $frameH): void
    {
        $sbW                = max(220, (int) ($this->sidebarWidth ?? 290));
        $this->sidebarWidth = $sbW;
        $panelX             = max(0, $frameW - $sbW);
        $tabH               = (int) ($this->tabBarHeight ?? 28);
        $tabW               = (int) floor($sbW / 4);

        // Sync depressed push-state (BM_SETCHECK) and active/inactive UTF-16 emoji on all 4 buttons
        foreach ($this->tabButtons as $idx => $hBtn) {
            if ($hBtn === 0) {
                continue;
            }
            $isOpen  = (($this->activeMask & (1 << $idx)) !== 0);
            $emoji   = $isOpen ? ($this->activeEmojis[$idx] ?? '📂') : ($this->inactiveEmojis[$idx] ?? '📁');
            $label   = $this->tabLabels[$idx] ?? '';
            $caption = $emoji . ' ' . $label;
            $bx      = $panelX + ($idx * $tabW);
            $bw      = ($idx === 3) ? ($sbW - ($tabW * 3)) : $tabW;

            $txtW = (int) $this->bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8ToWideAlloc', array($caption));
            if ($txtW !== 0) {
                $this->bridge->callWin32('user32.dll', 'SetWindowTextW', array($hBtn, $txtW));
                $this->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($txtW));
            }

            $this->bridge->callWin32('user32.dll', 'SendMessageA', array(
                $hBtn,
                self::BM_SETCHECK,
                $isOpen ? self::BST_CHECKED : self::BST_UNCHECKED,
                0,
            ));

            $this->bridge->callWin32('user32.dll', 'ShowWindow', array($hBtn, 5));
            $this->bridge->callWin32('user32.dll', 'SetWindowPos', array(
                $hBtn,
                0,
                $bx,
                0,
                $bw,
                $tabH,
                0x0050, // SWP_SHOWWINDOW | SWP_NOACTIVATE at HWND_TOP
            ));
            $this->bridge->callWin32('user32.dll', 'InvalidateRect', array($hBtn, 0, 1));
        }

        if ($this->activeMask === 0) {
            foreach ($this->panels as $panel) {
                if ($panel->hHeader !== 0) {
                    $this->bridge->callWin32('user32.dll', 'ShowWindow', array($panel->hHeader, 0));
                }
                $panel->setBounds(0, 0, 0, 0, false);
            }
            if ($this->hwndParent !== 0) {
                $this->bridge->callWin32('user32.dll', 'InvalidateRect', array($this->hwndParent, 0, 1));
            }
            return;
        }

        $visiblePanels = array();
        foreach ($this->panels as $idx => $panel) {
            if (($this->activeMask & (1 << $idx)) !== 0) {
                array_push($visiblePanels, $panel);
            } else {
                if ($panel->hHeader !== 0) {
                    $this->bridge->callWin32('user32.dll', 'ShowWindow', array($panel->hHeader, 0));
                }
                $panel->setBounds(0, 0, 0, 0, false);
            }
        }

        $count = count($visiblePanels);
if ($count === 0) {
return;
}
$bodyY     = $tabH;
$bodyH     = max(100, $frameH - $tabH);
$hdrH      = 22;
$perPanelH = max(80, (int) floor($bodyH / $count));
foreach ($visiblePanels as $idx => $panel) {
$panelY = $bodyY + ($idx * $perPanelH);
$panelH = ($idx === $count - 1) ? max(60, $frameH - $panelY) : $perPanelH;
if ($panel->hHeader !== 0) {
$st = $this->bridge->callWin32('user32.dll', 'GetWindowLongA', array($panel->hHeader, -16));
if (($st & 0x04000000) === 0) {
$this->bridge->callWin32('user32.dll', 'SetWindowLongA', array($panel->hHeader, -16, $st | 0x04000000));
}
$this->bridge->callWin32('user32.dll', 'ShowWindow', array($panel->hHeader, 5));
$this->bridge->callWin32('user32.dll', 'SetWindowPos', array(
$panel->hHeader,
0,
$panelX,
$panelY,
$sbW,
$hdrH,
0x0010,
));
}
$panel->setBounds($panelX, $panelY + $hdrH, $sbW, max(40, $panelH - $hdrH), true);
}
if ($this->hwndParent !== 0) {
$this->bridge->callWin32('user32.dll', 'InvalidateRect', array($this->hwndParent, 0, 1));
}
}
}