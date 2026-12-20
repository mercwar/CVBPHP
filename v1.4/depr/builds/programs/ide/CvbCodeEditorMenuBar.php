<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Native Win32 Popup Menu Bar for the Scintilla Code Editor MDI Child
 * Location: programs\ide\CvbCodeEditorMenuBar.php
 */
final class CvbCodeEditorMenuBar
{
    public const BAR_HEIGHT = 24;

    // Top-level menu strip buttons
    public const BTN_MENU_FILE   = 4101;
    public const BTN_MENU_EDIT   = 4102;
    public const BTN_MENU_SEARCH = 4103;
    public const BTN_MENU_BUILD  = 4104;

    // Dropdown command IDs
    public const CMD_FILE_SAVE        = 4201;
    public const CMD_FILE_RELOAD      = 4202;
    public const CMD_EDIT_UNDO        = 4210;
    public const CMD_EDIT_REDO        = 4211;
    public const CMD_EDIT_CUT         = 4212;
    public const CMD_EDIT_COPY        = 4213;
    public const CMD_EDIT_PASTE       = 4214;
    public const CMD_EDIT_SELECT_ALL  = 4215;
    public const CMD_EDIT_FORMAT      = 4216;
    public const CMD_SEARCH_FIND      = 4220;
    public const CMD_SEARCH_GOTO_LINE = 4221;
    public const CMD_BUILD_COMPILE    = 4230;
    public const CMD_BUILD_RUN        = 4231;

    private int $hwndParent    = 0;
    private int $hwndScintilla = 0;

    /** @var array<int, int> */
    private array $buttons = [];

    /** @var callable|null */
    private $onExternalCommand = null;

    public function setCommandCallback(?callable $onExternalCommand): void
    {
        $this->onExternalCommand = $onExternalCommand;
    }

    public function attach(int $hwndEditorChild, int $hwndScintilla, ?callable $onExternalCommand = null): void
    {
        $this->hwndParent    = $hwndEditorChild;
        $this->hwndScintilla = $hwndScintilla;
        if ($onExternalCommand !== null) {
            $this->onExternalCommand = $onExternalCommand;
        }

        // BS_FLAT (0x8000) | WS_CLIPSIBLINGS (0x04000000)
        $style = 0x8000 | 0x04000000;

        $items = [
            self::BTN_MENU_FILE   => ['label' => '&File',   'x' => 0,   'w' => 48],
            self::BTN_MENU_EDIT   => ['label' => '&Edit',   'x' => 48,  'w' => 48],
            self::BTN_MENU_SEARCH => ['label' => '&Search', 'x' => 96,  'w' => 60],
            self::BTN_MENU_BUILD  => ['label' => '&Build',  'x' => 156, 'w' => 54],
        ];

        foreach ($items as $id => $cfg) {
            $hwndBtn = AvisWinCtrl::createControl(
                $hwndEditorChild,
                'BUTTON',
                $id,
                $cfg['label'],
                $cfg['x'],
                0,
                $cfg['w'],
                self::BAR_HEIGHT,
                $style
            );
            if ($hwndBtn !== 0) {
                AvisWinCtrl::setBounds($hwndBtn, $cfg['x'], 0, $cfg['w'], self::BAR_HEIGHT);
                $this->buttons[$id] = $hwndBtn;
            }
        }
    }

    public function handleCommand(int $ctrlId): bool
    {
        if (isset($this->buttons[$ctrlId])) {
            $pickedId = $this->openDropdown($ctrlId, $this->buttons[$ctrlId]);
            if ($pickedId > 0) {
                if (!$this->handleCommand($pickedId) && $this->onExternalCommand !== null) {
                    ($this->onExternalCommand)($pickedId);
                }
            }
            return true;
        }

        if ($this->hwndScintilla === 0) {
            return false;
        }

        return match ($ctrlId) {
            self::CMD_EDIT_UNDO       => $this->sciMsg(2176),
            self::CMD_EDIT_REDO       => $this->sciMsg(2011),
            self::CMD_EDIT_CUT        => $this->sciMsg(2177),
            self::CMD_EDIT_COPY       => $this->sciMsg(2178),
            self::CMD_EDIT_PASTE      => $this->sciMsg(2179),
            self::CMD_EDIT_SELECT_ALL => $this->sciMsg(2013),
            default                   => false,
        };
    }

    private function sciMsg(int $msg, int $wParam = 0, int $lParam = 0): bool
    {
        AvisWin32::SendMessageA($this->hwndScintilla, $msg, $wParam, $lParam);
        return true;
    }

    private function openDropdown(int $menuBtnId, int $hwndBtn): int
    {
        $hPopup = (int) AvisWin32::CreatePopupMenu();
        if ($hPopup === 0) {
            return 0;
        }

        $MF_STRING    = 0x0000;
        $MF_SEPARATOR = 0x0800;

        switch ($menuBtnId) {
            case self::BTN_MENU_FILE:
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_FILE_SAVE, "Save Code\tCtrl+S");
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_FILE_RELOAD, 'Reload From Disk');
                break;

            case self::BTN_MENU_EDIT:
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_EDIT_UNDO, "Undo\tCtrl+Z");
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_EDIT_REDO, "Redo\tCtrl+Y");
                AvisWin32::AppendMenuA($hPopup, $MF_SEPARATOR, 0, '');
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_EDIT_CUT, "Cut\tCtrl+X");
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_EDIT_COPY, "Copy\tCtrl+C");
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_EDIT_PASTE, "Paste\tCtrl+V");
                AvisWin32::AppendMenuA($hPopup, $MF_SEPARATOR, 0, '');
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_EDIT_SELECT_ALL, "Select All\tCtrl+A");
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_EDIT_FORMAT, 'Format PHP Code');
                break;

            case self::BTN_MENU_SEARCH:
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_SEARCH_FIND, "Find...\tCtrl+F");
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_SEARCH_GOTO_LINE, "Go To Line...\tCtrl+G");
                break;

            case self::BTN_MENU_BUILD:
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_BUILD_COMPILE, "Compile Form + Code\tF7");
                AvisWin32::AppendMenuA($hPopup, $MF_STRING, self::CMD_BUILD_RUN, "Run .avis App\tF5");
                break;
        }

        $wr = AvisRegState::getWindowRect($hwndBtn);
        $x  = (int) ($wr['x'] ?? 0);
        $y  = (int) ($wr['y'] ?? 0) + self::BAR_HEIGHT;

        // TPM_RETURNCMD (0x0100) returns the selected menu ID directly
        $picked = (int) AvisWin32::TrackPopupMenu($hPopup, 0x0100, $x, $y, 0, $this->hwndParent, 0);
        AvisWin32::DestroyMenu($hPopup);
        return $picked;
    }
}