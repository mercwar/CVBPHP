<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Left Toolbox, Project Explorer & Ctags TreeViews + Right Property Inspector Dock
 * Location: programs\ide\CvbIdeDocks.php
 */
final class CvbIdeDocks
{
    public const EDIT_NEW_FILE   = 240;
    public const TREE_FILES      = 243;
    public const TREE_CTAGS      = 244;
    public const LIST_CONTROLS   = 401;
    public const COMBO_PROP      = 402;
    public const EDIT_PROP_VAL   = 403;
    public const BTN_APPLY_PROP  = 404;

    public int $hwndMdiClient   = 0;
    public int $hwndNewFile     = 0;
    public int $hwndTree        = 0;
    public int $hwndLblCtags    = 0;
    public int $hwndCtagsTree   = 0;
    public int $hwndLblDesigner = 0;
    public int $hwndCtrlList    = 0;
    public int $hwndLblProp     = 0;
    public int $hwndPropCombo   = 0;
    public int $hwndPropVal     = 0;
    public int $hwndBtnApply    = 0;
    public int $hwndStatus      = 0;

    public function build(int $hwndFrame): void
    {
        $frameStyle = (int) AvisWin32::GetWindowLongPtrA($hwndFrame, -16);
        AvisWin32::SetWindowLongPtrA($hwndFrame, -16, $frameStyle | 0x02000000 | 0x04000000);

        $clip = 0x04000000;

        // Slim Quick-Action Strip below Menu Bar
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_RUN, '▶ Run (F5)', 10, 4, 96, 24, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_SAVE, 'Save', 112, 4, 70, 24, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_TILE_V, 'Arrange', 188, 4, 72, 24, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_CASCADE, 'Cascade', 266, 4, 76, 24, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_WEB_PREVIEW, 'WebView2', 348, 4, 86, 24, $clip);

        // Left Dock: VB6 Toolbox
        AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'TOOLBOX', 10, 34, 230, 18, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_BUTTON, 'CommandButton', 10, 54, 112, 25, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_TEXTBOX, 'TextBox', 128, 54, 112, 25, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_LABEL, 'Label', 10, 83, 112, 25, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_LISTBOX, 'ListBox', 128, 83, 112, 25, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_COMBOBOX, 'ComboBox', 10, 112, 112, 25, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_CHECKBOX, 'CheckBox', 128, 112, 112, 25, $clip);

        // Left Dock: Project Explorer TreeView
        AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'PROJECT EXPLORER', 10, 146, 230, 18, $clip);
        $this->hwndNewFile = AvisWinCtrl::createControl($hwndFrame, 'EDIT', self::EDIT_NEW_FILE, 'Module1.avis', 10, 166, 230, 23, 0x0080 | $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::BTN_ADD_FILE, '+ Add File', 10, 193, 112, 24, $clip);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::BTN_REM_FILE, '- Remove File', 128, 193, 112, 24, $clip);
        $this->hwndTree = AvisTree::create($hwndFrame, self::TREE_FILES, 10, 222, 230, 280, 1);

        // Left Dock: Ctags Code Symbols TreeView
        $this->hwndLblCtags  = AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'CODE SYMBOLS (CTAGS)', 10, 508, 230, 18, $clip);
        $this->hwndCtagsTree = AvisTree::create($hwndFrame, self::TREE_CTAGS, 10, 528, 230, 300, 1);
        AvisTracker::bind('TREE_CTAGS', $this->hwndCtagsTree);

        // Center MDI Client Area
        $this->hwndMdiClient = AvisWinCtrl::createMdiClient($hwndFrame, 0, 5000, 250, 34, 870, 796);
        if ($this->hwndMdiClient !== 0) {
            $mdiStyle = (int) AvisWin32::GetWindowLongPtrA($this->hwndMdiClient, -16);
            AvisWin32::SetWindowLongPtrA($this->hwndMdiClient, -16, $mdiStyle | 0x02000000 | 0x04000000);
        }
        AvisTracker::bind('CVB_MDI_CLIENT', $this->hwndMdiClient);

        // Right Dock: Designer Controls & Property Inspector
        $this->hwndLblDesigner = AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'DESIGNER CONTROLS', 1130, 34, 320, 18, $clip);
        $this->hwndCtrlList    = AvisWinCtrl::createControl($hwndFrame, 'LISTBOX', self::LIST_CONTROLS, '', 1130, 54, 320, 295, 0x00200001 | $clip);

        $this->hwndLblProp   = AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'PROPERTY INSPECTOR', 1130, 360, 320, 18, $clip);
        $this->hwndPropCombo = AvisWinCtrl::createControl($hwndFrame, 'COMBOBOX', self::COMBO_PROP, '', 1130, 382, 320, 180, 0x00200003 | $clip);
        foreach (array('Name', 'Caption', 'Left', 'Top', 'Width', 'Height') as $prop) {
            AvisWinCtrl::addItem($this->hwndPropCombo, $prop);
        }
        AvisWinCtrl::setSelIndex($this->hwndPropCombo, 1);

        $this->hwndPropVal  = AvisWinCtrl::createControl($hwndFrame, 'EDIT', self::EDIT_PROP_VAL, '', 1130, 414, 230, 25, 0x0080 | $clip);
        $this->hwndBtnApply = AvisWinCtrl::createControl($hwndFrame, 'BUTTON', self::BTN_APPLY_PROP, 'Apply', 1367, 414, 83, 25, $clip);

        // Bottom Status Strip
        $this->hwndStatus = AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'CVBPHP v1.4 Studio Ready | Ctags & Explorer Online', 10, 834, 1445, 20, $clip);

        $this->resize($hwndFrame);
    }

    public function resize(int $hwndFrame): void
    {
        if ($hwndFrame === 0) {
            return;
        }

        $sz = AvisRegState::getClientSize($hwndFrame);
        $cw = max(760, (int) ($sz['cw'] ?? 0));
        $ch = max(460, (int) ($sz['ch'] ?? 0));

        $margin     = 10;
        $topY       = 34;
        $statusH    = 20;
        $statusY    = $ch - $statusH - 4;
        $dockBottom = $statusY - 6;
        $dockH      = max(240, $dockBottom - $topY);

        $leftW      = 230;
        $rightW     = 300;
        $rightX     = $cw - $rightW - $margin;

        $mdiX       = $margin + $leftW + $margin;
        $mdiW       = max(220, $rightX - $mdiX - $margin);

        // 1. Left Dock: Split remaining height evenly between Project Explorer Tree & Ctags Tree
        $treesTopY   = 222;
        $treesAvailH = max(160, $dockBottom - $treesTopY);
        $gapBetween  = 26;
        $filesTreeH  = max(70, (int) floor(($treesAvailH - $gapBetween) * 0.48));
        $ctagsLblY   = $treesTopY + $filesTreeH + 6;
        $ctagsTreeY  = $ctagsLblY + 20;
        $ctagsTreeH  = max(70, $dockBottom - $ctagsTreeY);

        if ($this->hwndTree !== 0) {
            AvisTree::resize($this->hwndTree, $margin, $treesTopY, $leftW, $filesTreeH);
        }
        if ($this->hwndLblCtags !== 0) {
            AvisWinCtrl::setBounds($this->hwndLblCtags, $margin, $ctagsLblY, $leftW, 18);
        }
        if ($this->hwndCtagsTree !== 0) {
            AvisTree::resize($this->hwndCtagsTree, $margin, $ctagsTreeY, $leftW, $ctagsTreeH);
        }

        // 2. Center MDI Canvas + Dock Minimized MDI Child Windows Along Bottom (WM_MDIICONARRANGE)
        if ($this->hwndMdiClient !== 0) {
            AvisWinCtrl::setBounds($this->hwndMdiClient, $mdiX, $topY, $mdiW, $dockH);
            AvisWin32::SendMessageA($this->hwndMdiClient, 0x0228, 0, 0);
        }

        // 3. Right Dock (Designer Controls + Property Inspector)
        $propSectionH = 92;
        $ctrlListH    = max(120, $dockH - $propSectionH - 30);
        $propTopY     = $topY + 20 + $ctrlListH + 10;

        if ($this->hwndLblDesigner !== 0) {
            AvisWinCtrl::setBounds($this->hwndLblDesigner, $rightX, $topY, $rightW, 18);
        }
        if ($this->hwndCtrlList !== 0) {
            AvisWinCtrl::setBounds($this->hwndCtrlList, $rightX, $topY + 20, $rightW, $ctrlListH);
        }
        if ($this->hwndLblProp !== 0) {
            AvisWinCtrl::setBounds($this->hwndLblProp, $rightX, $propTopY, $rightW, 18);
        }
        if ($this->hwndPropCombo !== 0) {
            AvisWinCtrl::setBounds($this->hwndPropCombo, $rightX, $propTopY + 22, $rightW, 180);
        }
        if ($this->hwndPropVal !== 0) {
            AvisWinCtrl::setBounds($this->hwndPropVal, $rightX, $propTopY + 54, $rightW - 90, 25);
        }
        if ($this->hwndBtnApply !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnApply, $rightX + ($rightW - 83), $propTopY + 54, 83, 25);
        }

        // 4. Bottom Status Bar
        if ($this->hwndStatus !== 0) {
            AvisWinCtrl::setBounds($this->hwndStatus, $margin, $statusY, $cw - ($margin * 2), $statusH);
        }

        // 5. Repaint frame & all docked controls cleanly
        AvisWin32::InvalidateRect($hwndFrame, 0, true);
        foreach (array(
            $this->hwndTree,
            $this->hwndLblCtags,
            $this->hwndCtagsTree,
            $this->hwndLblDesigner,
            $this->hwndCtrlList,
            $this->hwndLblProp,
            $this->hwndPropCombo,
            $this->hwndPropVal,
            $this->hwndBtnApply,
            $this->hwndStatus
        ) as $ctrlHwnd) {
            if ($ctrlHwnd !== 0) {
                AvisWin32::InvalidateRect($ctrlHwnd, 0, true);
                if (method_exists(AvisWin32::class, 'UpdateWindow')) {
                    AvisWin32::UpdateWindow($ctrlHwnd);
                }
            }
        }
    }

    public function refreshControls(array $controls, ?array $selected): void
    {
        AvisWinCtrl::clearItems($this->hwndCtrlList);
        foreach ($controls as $c) {
            $label = $c['name'] . ' (' . $c['vbType'] . ') [' . $c['x'] . ',' . $c['y'] . ' ' . $c['w'] . 'x' . $c['h'] . ']';
            AvisWinCtrl::addItem($this->hwndCtrlList, $label);
        }
        if ($selected !== null) {
            AvisWinCtrl::setText($this->hwndPropVal, (string) $selected['caption']);
        }
    }

public function getSelectedPropertyName(): string
{
$props = array('Name', 'Caption', 'Left', 'Top', 'Width', 'Height');
return $props[AvisWinCtrl::getSelIndex($this->hwndPropCombo)] ?? 'Caption';
}
public function syncPropertyValue(?array $selected): void
{
if ($selected === null) {
return;
}
$prop = $this->getSelectedPropertyName();
$val  = match ($prop) {
'Name'    => (string) $selected['name'],
'Caption' => (string) $selected['caption'],
'Left'    => (string) $selected['x'],
'Top'     => (string) $selected['y'],
'Width'   => (string) $selected['w'],
'Height'  => (string) $selected['h'],
default   => '',
};
AvisWinCtrl::setText($this->hwndPropVal, $val);
}
}