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
    private array $values = [];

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
        $this->items[] = ['name' => $name, 'type' => 'STATIC', 'id' => 0, 'text' => $text, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => 0];
        return $this;
    }

    public function addTextBox(string $name, string $defaultText, int $x, int $y, int $w, int $h = 24, bool $multiline = false): self
    {
        $style = $multiline ? (0x00200844 | 0x00100000) : 0x0080;
        $this->items[] = ['name' => $name, 'type' => 'EDIT', 'id' => 0, 'text' => $defaultText, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => $style];
        return $this;
    }

    public function addButton(string $name, int $buttonId, string $caption, int $x, int $y, int $w = 100, int $h = 28): self
    {
        $this->items[] = ['name' => $name, 'type' => 'BUTTON', 'id' => $buttonId, 'text' => $caption, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'style' => 0];
        return $this;
    }

    /**
     * Opens the dialog modally, disables the owner window until closed, and returns the clicked button ID.
     */
    public function showModal(): int
    {
        // Center over owner window if available
        $x = 260;
        $y = 180;
        if ($this->hwndOwner !== 0) {
            $rectPtr = AvisCore::alloc(16);
            if ($rectPtr !== 0) {
                try {
                    if ((int) AvisWin32::GetWindowRect($this->hwndOwner, $rectPtr) !== 0) {
                        $left   = AvisCore::readI32($rectPtr, 0);
                        $top    = AvisCore::readI32($rectPtr, 4);
                        $right  = AvisCore::readI32($rectPtr, 8);
                        $bottom = AvisCore::readI32($rectPtr, 12);
                        $x = max(20, $left + (int) ((($right - $left) - $this->width) / 2));
                        $y = max(20, $top + (int) ((($bottom - $top) - $this->height) / 2));
                    }
                } finally {
                    AvisCore::free($rectPtr);
                }
            }
            AvisWinCtrl::enable($this->hwndOwner, false);
        }

        // WS_OVERLAPPED | WS_CAPTION | WS_SYSMENU | WS_VISIBLE = 0x10C80000
        $this->hwndDlg = AvisWinCtrl::createWindow(
            $this->title,
            $x,
            $y,
            $this->width,
            $this->height,
            $this->hwndOwner,
            0,
            0x10C80000,
            0x00000001 // WS_EX_DLGMODALFRAME
        );

        if ($this->hwndDlg === 0) {
            if ($this->hwndOwner !== 0) {
                AvisWinCtrl::enable($this->hwndOwner, true);
            }
            return 0;
        }

        foreach ($this->items as $item) {
            $hCtrl = AvisWinCtrl::createControl(
                $this->hwndDlg,
                (string) $item['type'],
                (int) $item['id'],
                (string) $item['text'],
                (int) $item['x'],
                (int) $item['y'],
                (int) $item['w'],
                (int) $item['h'],
                (int) $item['style']
            );
            if ($hCtrl !== 0 && $item['name'] !== '') {
                $this->namedHandles[(string) $item['name']] = $hCtrl;
            }
        }

        AvisWinCtrl::show($this->hwndDlg, 5);
        AvisWin32::InvalidateRect($this->hwndDlg, 0, 1);
        AvisWin32::UpdateWindow($this->hwndDlg);

        while ((int) AvisWin32::IsWindow($this->hwndDlg) !== 0) {
            if (AvisWinCtrl::pumpMessages(0, 64) < 0) {
                break;
            }

            while (($cmd = AvisWinCtrl::popCommand($this->hwndDlg)) !== null) {
                if ($cmd['ctrlId'] > 0 && $cmd['notifyCode'] === 0) {
                    $this->resultBtnId = $cmd['ctrlId'];
                    $this->captureValues();
                    AvisWinCtrl::destroy($this->hwndDlg);
                    break 2;
                }
            }

            AvisWin32::Sleep(10);
        }

        $this->captureValues();

        if ($this->hwndOwner !== 0) {
            AvisWinCtrl::enable($this->hwndOwner, true);
            AvisWin32::SetForegroundWindow($this->hwndOwner);
        }

        return $this->resultBtnId;
    }

    public function getValue(string $name): string
    {
        return $this->values[$name] ?? '';
    }

    private function captureValues(): void
    {
        foreach ($this->namedHandles as $name => $hCtrl) {
            if ((int) AvisWin32::IsWindow($hCtrl) !== 0) {
                $this->values[$name] = AvisWinCtrl::getText($hCtrl, 16384);
            }
        }
    }

    /**
     * Ready-made styled About Box dialog for CVBPHP apps & the Studio IDE.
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
            ->addButton('btnOk', 1, 'OK', 386, 260, 100, 30)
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
                   ->addButton('btnOk', 1, 'OK', 202, 82, 100, 28)
                   ->addButton('btnCancel', 2, 'Cancel', 311, 82, 100, 28)
                   ->showModal();

        return $btn === 1 ? $dlg->getValue('txtInput') : null;
    }
}
