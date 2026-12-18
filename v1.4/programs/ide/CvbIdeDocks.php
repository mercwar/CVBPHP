<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Left Toolbox/Project Explorer Dock & Right Property Inspector Dock
 * Location: programs\ide\CvbIdeDocks.php
 */
final class CvbIdeDocks
{
    public const EDIT_NEW_FILE   = 240;
    public const TREE_FILES      = 243;
    public const LIST_CONTROLS   = 401;
    public const COMBO_PROP      = 402;
    public const EDIT_PROP_VAL   = 403;
    public const BTN_APPLY_PROP  = 404;

    public int $hwndMdiClient = 0;
    public int $hwndNewFile   = 0;
    public int $hwndTree      = 0;
    public int $hwndCtrlList  = 0;
    public int $hwndPropCombo = 0;
    public int $hwndPropVal   = 0;
    public int $hwndStatus    = 0;

    public function build(int $hwndFrame): void
    {
        // Slim Quick-Action Strip below Menu Bar
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_RUN, '▶ Run (F5)', 10, 4, 96, 24);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_SAVE, 'Save', 112, 4, 70, 24);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_TILE_V, 'Tile V', 188, 4, 68, 24);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_CASCADE, 'Cascade', 262, 4, 76, 24);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::CMD_WEB_PREVIEW, 'WebView2', 344, 4, 86, 24);

        // Left Dock: VB6 Toolbox
        AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'TOOLBOX', 10, 34, 220, 18);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_BUTTON, 'CommandButton', 10, 54, 107, 25);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_TEXTBOX, 'TextBox', 123, 54, 107, 25);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_LABEL, 'Label', 10, 83, 107, 25);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_LISTBOX, 'ListBox', 123, 83, 107, 25);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_COMBOBOX, 'ComboBox', 10, 112, 107, 25);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::TB_CHECKBOX, 'CheckBox', 123, 112, 107, 25);

        // Left Dock: Project Explorer
        AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'PROJECT EXPLORER', 10, 146, 220, 18);
        $this->hwndNewFile = AvisWinCtrl::createControl($hwndFrame, 'EDIT', self::EDIT_NEW_FILE, 'Module1.avis', 10, 166, 220, 23, 0x0080);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::BTN_ADD_FILE, '+ Add File', 10, 193, 107, 24);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', CvbIdeMenuBuilder::BTN_REM_FILE, '- Remove File', 123, 193, 107, 24);
        $this->hwndTree = AvisTree::create($hwndFrame, self::TREE_FILES, 10, 222, 220, 608);

        // Center MDI Client Area
        $this->hwndMdiClient = AvisWinCtrl::createMdiClient($hwndFrame, 0, 5000, 240, 34, 880, 796);
        AvisTracker::bind('CVB_MDI_CLIENT', $this->hwndMdiClient);

        // Right Dock: Designer Controls & Property Inspector
        AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'DESIGNER CONTROLS', 1130, 34, 325, 18);
        $this->hwndCtrlList = AvisWinCtrl::createControl($hwndFrame, 'LISTBOX', self::LIST_CONTROLS, '', 1130, 54, 325, 295, 0x00200001);

        AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'PROPERTY INSPECTOR', 1130, 360, 325, 18);
        $this->hwndPropCombo = AvisWinCtrl::createControl($hwndFrame, 'COMBOBOX', self::COMBO_PROP, '', 1130, 382, 325, 180, 0x00200003);
        foreach (['Name', 'Caption', 'Left', 'Top', 'Width', 'Height'] as $prop) {
            AvisWinCtrl::addItem($this->hwndPropCombo, $prop);
        }
        AvisWinCtrl::setSelIndex($this->hwndPropCombo, 1);

        $this->hwndPropVal = AvisWinCtrl::createControl($hwndFrame, 'EDIT', self::EDIT_PROP_VAL, '', 1130, 414, 235, 25, 0x0080);
        AvisWinCtrl::createControl($hwndFrame, 'BUTTON', self::BTN_APPLY_PROP, 'Apply', 1372, 414, 83, 25);

        // Bottom Status Strip
        $this->hwndStatus = AvisWinCtrl::createControl($hwndFrame, 'STATIC', 0, 'CVBPHP v1.4 Studio Ready | Menu Bar Online', 10, 834, 1445, 20);
    }

    /**
     * @param array<int, array<string, mixed>> $controls
     * @param array<string, mixed>|null $selected
     */
    public function refreshControls(array $controls, ?array $selected): void
    {
        AvisWinCtrl::clearItems($this->hwndCtrlList);
        foreach ($controls as $c) {
            AvisWinCtrl::addItem(
                $this->hwndCtrlList,
                sprintf('%s (%s) [%d,%d %dx%d]', $c['name'], $c['vbType'], $c['x'], $c['y'], $c['w'], $c['h'])
            );
        }
        if ($selected !== null) {
            AvisWinCtrl::setText($this->hwndPropVal, (string) $selected['caption']);
        }
    }

    public function getSelectedPropertyName(): string
    {
        $props = ['Name', 'Caption', 'Left', 'Top', 'Width', 'Height'];
        return $props[AvisWinCtrl::getSelIndex($this->hwndPropCombo)] ?? 'Caption';
    }

    /**
     * @param array<string, mixed>|null $selected
     */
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
