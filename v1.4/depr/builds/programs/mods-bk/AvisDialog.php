<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisCore.php';
require_once __DIR__ . '/AvisWinCtrl.php';
require_once __DIR__ . '/AvisWin32.php';

/**
 * CVBPHP v1.4 — Reusable Native Win32 Modal Dialog & About Box Builder
 * Location: programs\mods\AvisDialog.php
 */
final class AvisDialog
{
    public const BTN_OK     = 1;
    public const BTN_CANCEL = 2;
    public const BTN_YES    = 6;
    public const BTN_NO     = 7;

    private int $hwndOwner;
    private int $hwndDlg = 0;
    private int $width;
    private int $height;
    private string $title;

    /** @var array<int, array<string, mixed>> */
    private array $items = [];

    /** @var array<string, int> */
    private array $namedHandles = [];

    /** @var array<string, string> */
    private array $namedTypes = [];

    /** @var array<string, string> */
    private array $values = [];

    /** @var array<string, bool> */
    private array $checkedStates = [];

    private int $resultBtnId = 0;

    public function __construct(int $hwndOwner, string $title, int $width = 460, int $height = 280)
    {
        $this->hwndOwner = $hwndOwner;
        $this->title     = $title;
        $this->width     = $width;
        $this->height    = $height;
    }

    public function addLabel(string $name, string $text, int $x, int $y, int $w, int $h): self
    {
        $this->items[] = [
            'name' => $name, 'type' => 'STATIC', 'id' => 0, 'text' => $text,
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => 0x04000000,
        ];
        return $this;
    }

    public function addTextBox(string $name, string $defaultText, int $x, int $y, int $w, int $h = 24, bool $multiline = false): self
    {
        $style = $multiline ? (0x00200844 | 0x00100000 | 0x04000000) : (0x0080 | 0x00800000 | 0x04000000);
        $this->items[] = [
            'name' => $name, 'type' => 'EDIT', 'id' => 0, 'text' => $defaultText,
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => $style,
        ];
        return $this;
    }

    public function addCheckBox(string $name, string $caption, int $x, int $y, int $w = 220, int $h = 22, bool $checked = false): self
    {
        $this->items[] = [
            'name' => $name, 'type' => 'BUTTON', 'id' => 0, 'text' => $caption,
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => 0x00000003 | 0x04000000,
            'checked' => $checked,
        ];
        return $this;
    }

    /**
     * @param string[] $options
     */
    public function addComboBox(string $name, array $options, int $x, int $y, int $w = 220, int $h = 160, int $selectedIndex = 0): self
    {
        $this->items[] = [
            'name' => $name, 'type' => 'COMBOBOX', 'id' => 0, 'text' => '',
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => 0x00200003 | 0x04000000,
            'options' => $options, 'selectedIndex' => $selectedIndex,
        ];
        return $this;
    }

    /**
     * @param string[] $options
     */
    public function addListBox(string $name, array $options, int $x, int $y, int $w = 220, int $h = 120, int $selectedIndex = 0): self
    {
        $this->items[] = [
            'name' => $name, 'type' => 'LISTBOX', 'id' => 0, 'text' => '',
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => 0x00200001 | 0x00800000 | 0x04000000,
            'options' => $options, 'selectedIndex' => $selectedIndex,
        ];
        return $this;
    }

    public function addButton(string $name, int $buttonId, string $caption, int $x, int $y, int $w = 100, int $h = 28): self
    {
        $this->items[] = [
            'name' => $name, 'type' => 'BUTTON', 'id' => $buttonId, 'text' => $caption,
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => 0x04000000,
        ];
        return $this;
    }

    /**
     * Opens the dialog modally on top of the owner window without disabling the main frame's message pump.
     */
    public function showModal(): int
    {
        $x = 320;
        $y = 220;
        if ($this->hwndOwner !== 0) {
            $rectPtr = AvisCore::alloc(16);
            if ($rectPtr !== 0) {
                try {
                    if ((int) AvisWin32::GetWindowRect($this->hwndOwner, $rectPtr) !== 0) {
                        $left   = AvisCore::readI32($rectPtr, 0);
                        $top    = AvisCore::readI32($rectPtr, 4);
                        $right  = AvisCore::readI32($rectPtr, 8);
                        $bottom = AvisCore::readI32($rectPtr, 12);
                        if ($right > $left && $bottom > $top) {
                            $x = max(40, $left + (int) ((($right - $left) - $this->width) / 2));
                            $y = max(40, $top + (int) ((($bottom - $top) - $this->height) / 2));
                        }
                    }
                } finally {
                    AvisCore::free($rectPtr);
                }
            }
        }

        // WS_POPUP | WS_CAPTION | WS_SYSMENU | WS_VISIBLE (0x80C80000)
        $this->hwndDlg = AvisWinCtrl::createWindow(
            $this->title,
            $x,
            $y,
            $this->width,
            $this->height,
            0,
            0,
            0x80C80000,
            0x00000009 // WS_EX_TOPMOST | WS_EX_DLGMODALFRAME
        );

        if ($this->hwndDlg === 0 && $this->hwndOwner !== 0) {
            $this->hwndDlg = AvisWinCtrl::createWindow(
                $this->title,
                $x,
                $y,
                $this->width,
                $this->height,
                $this->hwndOwner,
                0,
                0x80C80000,
                0x00000009
            );
        }

        if ($this->hwndDlg === 0) {
            return 0;
        }

        $firstEdit    = 0;
        $hasMultiline = false;
        foreach ($this->items as $item) {
            $type  = (string) $item['type'];
            $style = (int) $item['style'];
            $hCtrl = AvisWinCtrl::createControl(
                $this->hwndDlg,
                $type,
                (int) $item['id'],
                (string) $item['text'],
                (int) $item['x'],
                (int) $item['y'],
                (int) $item['w'],
                (int) $item['h'],
                $style
            );

            if ($hCtrl !== 0) {
                if ($type === 'BUTTON' && isset($item['checked'])) {
                    AvisWinCtrl::setChecked($hCtrl, (bool) $item['checked']);
                }
                if (($type === 'COMBOBOX' || $type === 'LISTBOX') && isset($item['options']) && is_array($item['options'])) {
                    foreach ($item['options'] as $opt) {
                        AvisWinCtrl::addItem($hCtrl, (string) $opt);
                    }
                    AvisWinCtrl::setSelIndex($hCtrl, (int) ($item['selectedIndex'] ?? 0));
                }
                if ($item['name'] !== '') {
                    $name                      = (string) $item['name'];
                    $this->namedHandles[$name] = $hCtrl;
                    $this->namedTypes[$name]   = $type;
                }
                if ($type === 'EDIT') {
                    if ($firstEdit === 0) {
                        $firstEdit = $hCtrl;
                    }
                    if (($style & 0x0004) !== 0) {
                        $hasMultiline = true;
                    }
                }
            }
        }

        // Force dialog visible, topmost (-1 = HWND_TOPMOST), and focused
        AvisWinCtrl::show($this->hwndDlg, 5);
        AvisCore::call('user32.dll', 'SetWindowPos', $this->hwndDlg, -1, $x, $y, $this->width, $this->height, 0x0040);
        AvisCore::call('user32.dll', 'SetForegroundWindow', $this->hwndDlg);
        if ($firstEdit !== 0) {
            AvisWinCtrl::setFocus($firstEdit);
        }
        AvisWin32::InvalidateRect($this->hwndDlg, 0, 1);
        AvisWin32::UpdateWindow($this->hwndDlg);

        $wasEnterDown = (((int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x0D) & 0x8000) !== 0);
        $wasEscDown   = (((int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x1B) & 0x8000) !== 0);

        try {
            while ((int) AvisWin32::IsWindow($this->hwndDlg) !== 0) {
                if (AvisWinCtrl::pumpMessages(0, 64) < 0) {
                    break;
                }

                while (($cmd = AvisWinCtrl::popCommand($this->hwndDlg)) !== null) {
                    $cid = (int) ($cmd['ctrlId'] ?? 0);
                    $nc  = (int) ($cmd['notifyCode'] ?? 0);
                    if ($cid > 0 && $nc === 0) {
                        $this->resultBtnId = $cid;
                        $this->captureValues();
                        AvisWinCtrl::destroy($this->hwndDlg);
                        break 2;
                    }
                }

                $isEnterDown = (((int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x0D) & 0x8000) !== 0);
                $isEscDown   = (((int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x1B) & 0x8000) !== 0);

                if (!$hasMultiline && $isEnterDown && !$wasEnterDown) {
                    $this->resultBtnId = self::BTN_OK;
                    $this->captureValues();
                    AvisWinCtrl::destroy($this->hwndDlg);
                    break;
                }
                if ($isEscDown && !$wasEscDown) {
                    $this->resultBtnId = self::BTN_CANCEL;
                    $this->captureValues();
                    AvisWinCtrl::destroy($this->hwndDlg);
                    break;
                }

                $wasEnterDown = $isEnterDown;
                $wasEscDown   = $isEscDown;

                AvisWin32::Sleep(10);
            }
        } finally {
            $this->captureValues();
            if ((int) AvisWin32::IsWindow($this->hwndDlg) !== 0) {
                AvisWinCtrl::destroy($this->hwndDlg);
            }
            if ($this->hwndOwner !== 0) {
                AvisCore::call('user32.dll', 'SetForegroundWindow', $this->hwndOwner);
            }
        }

        return $this->resultBtnId;
    }

public function getValue(string $name): string
{
return $this->values[$name] ?? '';
}
public function isChecked(string $name): bool
{
return $this->checkedStates[$name] ?? false;
}
private function captureValues(): void
{
foreach ($this->namedHandles as $name => $hCtrl) {
if ((int) AvisWin32::IsWindow($hCtrl) === 0) {
continue;
}
$type = $this->namedTypes[$name] ?? 'EDIT';
if ($type === 'BUTTON') {
$this->checkedStates[$name] = AvisWinCtrl::getChecked($hCtrl);
} else {
$this->values[$name] = AvisWinCtrl::getText($hCtrl, 16384);
}
}
}
/**
* Ready-made styled About Box dialog for CVBPHP apps & the Studio IDE (Legacy API preserved).
*/
public static function showAbout(
int $hwndOwner,
string $appName,
string $version,
string $subtitle,
string $detailsText
): void {
$dlg = new self($hwndOwner, 'About ' . $appName, 520, 340);
$dlg->addLabel('lblTitle', "{$appName}  —  {$version}", 18, 16, 470, 24)
->addLabel('lblSub', $subtitle, 18, 42, 470, 22)
->addTextBox('txtDetails', $detailsText, 18, 74, 468, 175, true)
->addButton('btnOk', self::BTN_OK, 'OK', 386, 260, 100, 30)
->showModal();
}
/**
* Ready-made single-line Input Prompt dialog (replaces VB6 InputBox()).
*/
public static function inputBox(int $hwndOwner, string $title, string $prompt, string $default = ''): ?string
{
$dlg = new self($hwndOwner, $title, 440, 175);
$btn = $dlg->addLabel('lblPrompt', $prompt, 16, 14, 395, 22)
->addTextBox('txtInput', $default, 16, 42, 395, 25, false)
->addButton('btnOk', self::BTN_OK, 'OK', 202, 82, 100, 28)
->addButton('btnCancel', self::BTN_CANCEL, 'Cancel', 311, 82, 100, 28)
->showModal();
return $btn === self::BTN_OK ? $dlg->getValue('txtInput') : null;
}
/**
* Ready-made Yes / No confirmation modal dialog.
*/
public static function confirm(int $hwndOwner, string $title, string $message): bool
{
$dlg = new self($hwndOwner, $title, 420, 160);
$btn = $dlg->addLabel('lblMsg', $message, 16, 18, 376, 44)
->addButton('btnYes', self::BTN_YES, 'Yes', 184, 74, 96, 28)
->addButton('btnNo', self::BTN_NO, 'No', 292, 74, 96, 28)
->showModal();
return $btn === self::BTN_YES;
}
}