<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Form Designer, Toolbox, Property Inspector & MDI Layout Handler
 * Location: programs\ide\CvbIdeDesignerHandler.php
 */
final class CvbIdeDesignerHandler
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    public function placeControl(string $vbType, string $caption = ''): void
    {
        $ctrl = $this->ide->designer->addControl($this->ide->children->mdiFormDesign, $vbType, $caption);
        $this->ensureEventStub($ctrl);
        $this->ide->docks->refreshControls($this->ide->designer->controls, $this->ide->designer->getSelected());
        $this->ide->frameManager->forceRepaintAll();
    }

    /**
     * @param array<string, mixed> $control
     */
    public function ensureEventStub(array $control): void
    {
        $name   = (string) $control['name'];
        $vbType = (string) $control['vbType'];
        $method = ($vbType === 'CommandButton') ? ($name . '_Click') : ($name . '_Change');

        if ($this->ide->activeFile === '') {
            $this->ide->codeBuffer = AvisRich::getText($this->ide->children->hwndRichCode, 65536);
        }
        if (str_contains($this->ide->codeBuffer, 'function ' . $method . '(')) {
            return;
        }

        $stub = <<<PHP
public function {$method}(): void
{
    AvisBox::show('CVBPHP Event', '{$method} fired!');
}
PHP;

        $buf = rtrim($this->ide->codeBuffer);
        if (preg_match('/^\s*(?:final\s+|abstract\s+)?class\s+/im', $buf) && str_ends_with($buf, '}')) {
            $indentedStub = implode("\r\n", array_map(
                static fn(string $line): string => '    ' . $line,
                explode("\n", str_replace("\r\n", "\n", $stub))
            ));
            $buf = rtrim(substr($buf, 0, -1)) . "\r\n\r\n" . $indentedStub . "\r\n}";
        } else {
            $buf = $buf . "\r\n\r\n" . $stub . "\r\n";
        }

        $this->ide->codeBuffer = $buf;
        if ($this->ide->activeFile === '') {
            AvisRich::setText($this->ide->children->hwndRichCode, $this->ide->codeBuffer);
            if (isset($this->ide->ctags)) {
                $this->ide->ctags->refreshFromSource($this->ide->codeBuffer, 'Form1.cvbphp', true);
            }
        }
    }

    public function handle(int $ctrlId, int $notify): bool
    {
        $docks    = $this->ide->docks;
        $children = $this->ide->children;
        $designer = $this->ide->designer;

        switch ($ctrlId) {
            case CvbIdeCommandRouter::menuConst('TB_BUTTON'):
                $this->placeControl('CommandButton');
                return true;
            case CvbIdeCommandRouter::menuConst('TB_TEXTBOX'):
                $this->placeControl('TextBox');
                return true;
            case CvbIdeCommandRouter::menuConst('TB_LABEL'):
                $this->placeControl('Label');
                return true;
            case CvbIdeCommandRouter::menuConst('TB_LISTBOX'):
                $this->placeControl('ListBox');
                return true;
            case CvbIdeCommandRouter::menuConst('TB_COMBOBOX'):
                $this->placeControl('ComboBox');
                return true;
            case CvbIdeCommandRouter::menuConst('TB_CHECKBOX'):
                $this->placeControl('CheckBox');
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_VIEW_DESIGN'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiFormDesign);
                $designer->syncAllBounds();
                return true;
            case CvbIdeCommandRouter::menuConst('CMD_VIEW_CODE'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                return true;
            case CvbIdeCommandRouter::menuConst('CMD_VIEW_CONSOLE'):
                AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiConsole);
                return true;
            case CvbIdeCommandRouter::menuConst('CMD_WEB_PREVIEW'):
                $children->openWebView($docks->hwndMdiClient);
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_TILE_V'):
                AvisWinCtrl::mdiTile($docks->hwndMdiClient, false);
                $this->ide->frameManager->forceRepaintAll();
                return true;
            case CvbIdeCommandRouter::menuConst('CMD_TILE_H'):
                AvisWinCtrl::mdiTile($docks->hwndMdiClient, true);
                $this->ide->frameManager->forceRepaintAll();
                return true;
            case CvbIdeCommandRouter::menuConst('CMD_CASCADE'):
                AvisWinCtrl::mdiCascade($docks->hwndMdiClient);
                $this->ide->frameManager->forceRepaintAll();
                return true;

            case CvbIdeDocks::LIST_CONTROLS:
                if ($notify === 1) {
                    $designer->selectIndex(AvisWinCtrl::getSelIndex($docks->hwndCtrlList));
                    $docks->syncPropertyValue($designer->getSelected());
                }
                return true;

            case CvbIdeDocks::COMBO_PROP:
                if ($notify === 1) {
                    $docks->syncPropertyValue($designer->getSelected());
                }
                return true;

            case CvbIdeDocks::BTN_APPLY_PROP:
                $prop = $docks->getSelectedPropertyName();
                $val  = AvisWinCtrl::getText($docks->hwndPropVal, 1024);
                $designer->updateProperty($prop, $val);
                $docks->refreshControls($designer->controls, $designer->getSelected());
                $this->ide->frameManager->forceRepaintAll();
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_EVENT_SUB'):
                $sel = $designer->getSelected();
                if ($sel !== null) {
                    $this->ide->activeFile = '';
                    $this->ensureEventStub($sel);
                    AvisWinCtrl::setText($children->mdiCodeEditor, 'Form1.cvbphp [Code]');
                    AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                }
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_CLEAR_FORM'):
                $designer->clearAll();
                $docks->refreshControls($designer->controls, null);
                $this->ide->frameManager->forceRepaintAll();
                return true;
        }

        return false;
    }
}
