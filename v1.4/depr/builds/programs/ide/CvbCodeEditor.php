<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Code-Behind Editor & VB Event Handler Stub Generator
 * Location: programs\ide\CvbCodeEditor.php
 */
final class CvbCodeEditor
{
    public string $codeBuffer = '';

    private int $lastW = -1;
    private int $lastH = -1;

    public function __construct()
    {
        $this->codeBuffer = <<<'PHP'
public function Form_Load(): void
{
    // Runs automatically when the CVBPHP form opens
    // Access any control via $this->ui->setText($this->controls['txtTextBox1'], 'Ready');
    // Send live DOS or Winsock commands via $this->bus->sendDosCommand('echo CVBPHP_ONLINE');
}
PHP;
    }

    /**
     * Resizes the Scintilla control to fill its parent MDI child client area.
     */
    public function resizeEditor(int $hwndEditorParent, int $hwndScintilla, int $topOffset = 0, bool $force = false): void
    {
        if ($hwndEditorParent === 0 || $hwndScintilla === 0) {
            return;
        }
        if (CvbIdeMdiChildren::isMinimized($hwndEditorParent)) {
            return;
        }

        $cs = AvisRegState::getClientSize($hwndEditorParent);
        $cw = (int) ($cs['cw'] ?? 0);
        $ch = (int) ($cs['ch'] ?? 0);

        if ($cw <= 0 || $ch <= 0) {
            $wr = AvisRegState::getWindowRect($hwndEditorParent);
            $cw = (int) ($wr['w'] ?? 0) - 16;
            $ch = (int) ($wr['h'] ?? 0) - 38;
        }

        if ($cw < 80 || $ch < 60) {
            return;
        }

        if (!$force && $cw === $this->lastW && $ch === $this->lastH) {
            return;
        }

        $this->lastW = $cw;
        $this->lastH = $ch;

        $h = max(40, $ch - $topOffset);
        AvisWinCtrl::setBounds($hwndScintilla, 0, $topOffset, $cw, $h);
        AvisWin32::InvalidateRect($hwndScintilla, 0, true);
    }

    /**
     * Appends a VB-style event handler stub if it does not already exist in the code buffer.
     */
    public function ensureEventStub(array $control): void
    {
        $name   = (string) $control['name'];
        $vbType = (string) $control['vbType'];

        $eventMethod = match ($vbType) {
            'CommandButton' => $name . '_Click',
            'TextBox', 'RichTextBox', 'ListBox', 'ComboBox' => $name . '_Change',
            default => $name . '_Action',
        };

        if (str_contains($this->codeBuffer, 'function ' . $eventMethod . '(')) {
            return;
        }

        $stub = <<<PHP

public function {$eventMethod}(): void
{
    // Event handler for {$name} ({$vbType})
    \$this->matrix->call('avis_box.dll', 'AvisBox_ShowReportA', 'CVBPHP Event', __FILE__, __LINE__, '{$eventMethod} fired!', 'CVBPHP v1.4');
}
PHP;

        $this->codeBuffer = rtrim($this->codeBuffer) . "\r\n" . $stub . "\r\n";
    }
}
