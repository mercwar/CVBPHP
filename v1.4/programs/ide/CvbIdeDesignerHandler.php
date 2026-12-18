<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Form Designer Command & Event-Stub Handler
 * Location: programs\ide\CvbIdeDesignerHandler.php
 */
final class CvbIdeDesignerHandler
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    public function handle(int $ctrlId, int $notify): bool
    {
        $toolboxMap = array(
            CvbIdeCommandRouter::menuConst('TOOL_POINTER')  => '',
            CvbIdeCommandRouter::menuConst('TOOL_BUTTON')   => 'BUTTON',
            CvbIdeCommandRouter::menuConst('TOOL_LABEL')    => 'LABEL',
            CvbIdeCommandRouter::menuConst('TOOL_TEXTBOX')  => 'TEXTBOX',
            CvbIdeCommandRouter::menuConst('TOOL_LISTBOX')  => 'LISTBOX',
            CvbIdeCommandRouter::menuConst('TOOL_COMBOBOX') => 'COMBOBOX',
            CvbIdeCommandRouter::menuConst('TOOL_CHECKBOX') => 'CHECKBOX',
            CvbIdeCommandRouter::menuConst('TOOL_RADIO')    => 'RADIO',
            CvbIdeCommandRouter::menuConst('TOOL_GROUPBOX') => 'GROUPBOX',
            CvbIdeCommandRouter::menuConst('TOOL_PROGRESS') => 'PROGRESS',
        );

        if (isset($toolboxMap[$ctrlId])) {
            $vbType = $toolboxMap[$ctrlId];
            if ($vbType !== '') {
                $this->placeControl($vbType);
            }
            return true;
        }

        if ($ctrlId === CvbIdeCommandRouter::menuConst('CMD_VIEW_DESIGNER')
            || $ctrlId === CvbIdeCommandRouter::menuConst('TB_DESIGNER')) {
            $hwndDesign = $this->ide->children->mdiFormDesign;
            if ($hwndDesign !== 0) {
                AvisWinCtrl::mdiActivate($this->ide->docks->hwndMdiClient, $hwndDesign);
            }
            return true;
        }

        if ($ctrlId === CvbIdeCommandRouter::menuConst('CMD_DELETE_CONTROL')
            || $ctrlId === CvbIdeCommandRouter::menuConst('BTN_DEL_CTRL')) {
            if (method_exists($this->ide->designer, 'deleteSelected')) {
                $this->ide->designer->deleteSelected();
            }
            $this->syncDesignerAndProperties();
            return true;
        }

        if ($ctrlId === CvbIdeCommandRouter::menuConst('BTN_APPLY_PROPS')) {
            if (method_exists($this->ide->docks, 'applyPropertiesToDesigner')) {
                $this->ide->docks->applyPropertiesToDesigner($this->ide->designer);
            }
            $this->syncDesignerAndProperties();
            return true;
        }

        if ($ctrlId === CvbIdeCommandRouter::menuConst('CMD_EXPORT_FORM')
            || $ctrlId === CvbIdeCommandRouter::menuConst('BTN_GEN_CODE')) {
            $this->exportFormCodeToEditor();
            return true;
        }

        return false;
    }

    public function placeControl(string $vbType, string $caption = ''): void
    {
        $hwndCanvas = $this->ide->children->mdiFormDesign;
        if ($hwndCanvas === 0) {
            return;
        }

        if (method_exists($this->ide->designer, 'addControl')) {
            $ctrl = $this->ide->designer->addControl($hwndCanvas, $vbType, $caption);
            if (is_array($ctrl)) {
                $this->ensureEventStub($ctrl);
            }
        }
        $this->syncDesignerAndProperties();
    }

    /**
     * @param array<string, mixed> $control
     */
    /**
     * @param array<string, mixed> $control
     */
    public function ensureEventStub(array $control): void
    {
        $name = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($control['name'] ?? 'Control1'));
        $type = strtoupper((string) ($control['win32Type'] ?? $control['type'] ?? 'BUTTON'));

        $eventSuffix = ($type === 'BUTTON') ? '_Click' : '_Change';
        $fnName      = $name . $eventSuffix;
        $code        = $this->getEditorText();

        if ($code === '' || preg_match('/\bfunction\s+' . preg_quote($fnName, '/') . '\s*\(/i', $code)) {
            return;
        }

        $closeTag = chr(63) . chr(62);
        $stub     = "\r\npublic function {$fnName}(): void\r\n{\r\n    AvisBox::show('{$name}', '{$fnName} triggered!');\r\n}\r\n";

        if (str_ends_with(rtrim($code), $closeTag)) {
            $trimmed = rtrim($code);
            $base    = substr($trimmed, 0, strlen($trimmed) - strlen($closeTag));
            $updated = rtrim($base) . "\r\n" . $stub . $closeTag . "\r\n";
        } else {
            $updated = rtrim($code) . "\r\n" . $stub;
        }

        $this->setEditorText($updated);
    }


    private function syncDesignerAndProperties(): void
    {
        $hwndCanvas = $this->ide->children->mdiFormDesign;
        if ($hwndCanvas !== 0) {
            AvisWin32::InvalidateRect($hwndCanvas, 0, true);
            AvisWin32::UpdateWindow($hwndCanvas);
        }
        if (method_exists($this->ide->docks, 'syncPropertiesFromDesigner')) {
            $this->ide->docks->syncPropertiesFromDesigner($this->ide->designer);
        }
    }

    private function exportFormCodeToEditor(): void
    {
        if (!method_exists($this->ide->designer, 'generatePhpCode')) {
            return;
        }
        $generated = (string) $this->ide->designer->generatePhpCode();
        if ($generated !== '') {
            $this->setEditorText($generated);
        }
    }

    private function getEditorText(): string
    {
        $hEditor = $this->ide->children->hwndRichCode;
        if ($hEditor !== 0) {
            return AvisRich::getText($hEditor);
        }
        return '';
    }

    private function setEditorText(string $text): void
    {
        $hEditor = $this->ide->children->hwndRichCode;
        if ($hEditor !== 0) {
            AvisRich::setText($hEditor, $text);
        }
    }
}
