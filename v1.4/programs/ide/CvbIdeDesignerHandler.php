<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbIdeWorkspaceHandler.php';

/**
 * CVBPHP v1.4 — VB6 Form Designer & Property Inspector Handler
 * Location: programs\ide\CvbIdeDesignerHandler.php
 */
final class CvbIdeDesignerHandler
{
    private CvbMdiIde $ide;
    private CvbIdeWorkspaceHandler $workspaceHandler;
    private string $lastDesignerTag = '';
    private string $lastPropertyTag = '';

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide              = $ide;
        $this->workspaceHandler = new CvbIdeWorkspaceHandler($ide);
    }

    public function handle(int $ctrlId, int $notify): bool
    {
        if ($this->workspaceHandler->handle($ctrlId, fn() => $this->syncDesignerAndProperties())) {
            return true;
        }

        $toolboxMap = array(
            CvbIdeMenuBuilder::TB_BUTTON   => 'CommandButton',
            CvbIdeMenuBuilder::TB_TEXTBOX  => 'TextBox',
            CvbIdeMenuBuilder::TB_LABEL    => 'Label',
            CvbIdeMenuBuilder::TB_LISTBOX  => 'ListBox',
            CvbIdeMenuBuilder::TB_COMBOBOX => 'ComboBox',
            CvbIdeMenuBuilder::TB_CHECKBOX => 'CheckBox',
        );

        if (isset($toolboxMap[$ctrlId])) {
            $this->placeControl($toolboxMap[$ctrlId]);
            return true;
        }

        if ($ctrlId === CvbIdeDocks::BTN_APPLY_PROP) {
            $this->applySelectedProperty();
            return true;
        }

        switch ($ctrlId) {
            case CvbDesignerTreeDock::CTX_VIEW_CODE:
                $this->jumpToSelectedControlEventCode();
                return true;

            case CvbDesignerTreeDock::CTX_VIEW_DESIGN:
                if ($this->ide->children->mdiFormDesign !== 0) {
                    AvisWinCtrl::mdiActivate($this->ide->docks->hwndMdiClient, $this->ide->children->mdiFormDesign);
                }
                return true;

            case CvbDesignerTreeDock::CTX_DUPLICATE_CTRL:
                $this->duplicateSelectedControl();
                return true;

            case CvbDesignerTreeDock::CTX_DELETE_CTRL:
                $this->deleteSelectedControl();
                return true;

            case CvbPropertyTreeDock::CTX_VB6_DESCRIPTION:
                $this->ide->docks->propertyTree->toggleDescription();
                $this->ide->docks->resize($this->ide->frameManager->hwndFrame);
                return true;

            case CvbPropertyTreeDock::CTX_VB6_CATEGORIZED:
                $this->ide->docks->propertyTree->setCategorized(true);
                $this->syncDesignerAndProperties();
                return true;

            case CvbPropertyTreeDock::CTX_VB6_ALPHABETIC:
                $this->ide->docks->propertyTree->setCategorized(false);
                $this->syncDesignerAndProperties();
                return true;

            case CvbPropertyTreeDock::CTX_VB6_DOCKABLE:
                $this->ide->docks->propertyTree->toggleDockable();
                return true;

            case CvbPropertyTreeDock::CTX_VB6_HIDE:
                $this->ide->docks->propertyTree->setHidden(true);
                $this->ide->docks->resize($this->ide->frameManager->hwndFrame);
                return true;
				            case CvbDesignerTreeDock::CTX_ADD_EVENT_STUB:
                $sel = $this->getSelectedControl();
                if ($sel !== null) {
                    $this->ensureEventStub($sel);
                    AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Event stub verified for ' . ($sel['name'] ?? 'Control'));
                }
                return true;

            case CvbDesignerTreeDock::CTX_SNAP_CTRL_GRID:
                $this->snapSelectedControlToGrid(8);
                return true;

            case CvbDesignerTreeDock::CTX_ADD_BTN_QUICK:
                $this->placeControl('CommandButton');
                return true;

            case CvbDesignerTreeDock::CTX_ADD_TXT_QUICK:
                $this->placeControl('TextBox');
                return true;

            case CvbDesignerTreeDock::CTX_ADD_LBL_QUICK:
                $this->placeControl('Label');
                return true;

            case CvbDesignerTreeDock::CTX_REFRESH_PROJECT:
                $this->syncDesignerAndProperties();
                return true;

            case CvbDesignerTreeDock::CTX_RUN_PROJECT:
                $this->ide->commandRouter->handleCommand(CvbIdeMenuBuilder::CMD_RUN, 0);
                return true;

        }

        return false;
    }
    private function snapSelectedControlToGrid(int $grid = 8): void
    {
        $sel = $this->getSelectedControl();
        if ($sel === null) {
            return;
        }

        $snap = static fn(int $v, int $min): int => max($min, (int) (round($v / $grid) * $grid));

        $updates = array(
            'Left'   => (string) $snap((int) ($sel['x'] ?? 0), 0),
            'Top'    => (string) $snap((int) ($sel['y'] ?? 0), 0),
            'Width'  => (string) $snap((int) ($sel['w'] ?? 80), 16),
            'Height' => (string) $snap((int) ($sel['h'] ?? 24), 16),
        );

        foreach ($updates as $prop => $val) {
            if (method_exists($this->ide->designer, 'updateSelectedProperty')) {
                $this->ide->designer->updateSelectedProperty($prop, $val);
            } elseif (method_exists($this->ide->designer, 'setSelectedProperty')) {
                $this->ide->designer->setSelectedProperty($prop, $val);
            }
        }

        $this->syncDesignerAndProperties();
    }

    private float $lastPollMs = 0.0;

    public function pollTreeSelections(): void
    {
        // 1. Never rebuild or load files while the left mouse button is still held down on a TreeView
        $lBtnState = (int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x01);
        if (($lBtnState & 0x8000) !== 0) {
            return;
        }

        // 2. Throttle polling to every 120ms to keep the UI pump responsive
        $nowMs = microtime(true) * 1000.0;
        if (($nowMs - $this->lastPollMs) < 120.0) {
            return;
        }
        $this->lastPollMs = $nowMs;

        // 3. Check Designer & Project TreeView selection
        $dTag = $this->ide->docks->designerTree->getSelectedTag();
        if ($dTag !== '' && $dTag !== $this->lastDesignerTag) {
            $this->lastDesignerTag = $dTag;

            if (str_starts_with($dTag, 'ctrl:')) {
                $this->selectControlByIndexWithoutTreeWipe((int) substr($dTag, 5));
            } elseif (str_starts_with($dTag, 'projfile:') || str_starts_with($dTag, 'file:')) {
                $this->openSelectedTreeFile();
            }
        }

        // 4. Check Property Inspector TreeView selection
        $pTag = $this->ide->docks->propertyTree->getSelectedTag();
        if ($pTag !== '' && $pTag !== $this->lastPropertyTag) {
            $this->lastPropertyTag = $pTag;
            $selected = $this->getSelectedControl();

            if (str_starts_with($pTag, 'prop:')) {
                $this->ide->docks->propertyTree->syncFromSelection($selected, $this->ide->docks->hwndPropVal);
            } elseif (str_starts_with($pTag, 'event:')) {
                $this->jumpToSelectedControlEventCode();
            }
        }
    }

    private function selectControlByIndexWithoutTreeWipe(int $index): void
    {
        if (method_exists($this->ide->designer, 'selectIndex')) {
            $this->ide->designer->selectIndex($index);
        } elseif (method_exists($this->ide->designer, 'setSelectedIndex')) {
            $this->ide->designer->setSelectedIndex($index);
        }

        $hwndCanvas = $this->ide->children->mdiFormDesign;
        if ($hwndCanvas !== 0) {
            AvisWin32::InvalidateRect($hwndCanvas, 0, true);
        }

        // Only update the Property Inspector—do NOT destroy/rebuild the Designer Tree being clicked
        $selected = $this->getSelectedControl();
        $this->ide->docks->propertyTree->rebuild($selected, $this->ide->docks->hwndPropVal);
    }

    private function openSelectedTreeFile(): void
    {
        $tag  = $this->ide->docks->designerTree->getSelectedTag();
        $path = str_starts_with($tag, 'projfile:') ? substr($tag, 9)
              : (str_starts_with($tag, 'file:') ? substr($tag, 5) : '');

        if ($path === '' || !is_file($path)) {
            return;
        }

        $ws = $this->ide->docks->designerTree->workspace;
        // Skip reload if this file is already open in the editor
        if (strcasecmp($path, $ws->getActiveFilePath()) === 0) {
            return;
        }

        $code = $ws->loadFile($path);
        $this->workspaceHandler->setEditorText($code);
        $this->ide->docks->recordOpenedFile($path);
        $this->workspaceHandler->updateChildWindowTitles(basename($path));
        AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Opened: ' . basename($path));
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
    public function ensureEventStub(array $control): void
    {
        $name   = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($control['name'] ?? 'Control1'));
        $vbType = (string) ($control['vbType'] ?? 'CommandButton');

        $eventSuffix = (strcasecmp($vbType, 'CommandButton') === 0 || strcasecmp($vbType, 'BUTTON') === 0)
            ? '_Click'
            : '_Change';
        $fnName = $name . $eventSuffix;
        $code   = $this->workspaceHandler->getEditorText();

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

        $this->workspaceHandler->setEditorText($updated);
    }

    public function syncDesignerAndProperties(): void
    {
        $hwndCanvas = $this->ide->children->mdiFormDesign;
        if ($hwndCanvas !== 0) {
            AvisWin32::InvalidateRect($hwndCanvas, 0, true);
            AvisWin32::UpdateWindow($hwndCanvas);
        }

        $controls = method_exists($this->ide->designer, 'getControls')
            ? $this->ide->designer->getControls()
            : array();
        $selected = $this->getSelectedControl();

        $this->ide->docks->refreshControls($controls, $selected);
    }

    private function selectControlByIndex(int $index): void
    {
        if (method_exists($this->ide->designer, 'selectIndex')) {
            $this->ide->designer->selectIndex($index);
        } elseif (method_exists($this->ide->designer, 'setSelectedIndex')) {
            $this->ide->designer->setSelectedIndex($index);
        }
        $this->syncDesignerAndProperties();
    }

    private function duplicateSelectedControl(): void
    {
        $sel = $this->getSelectedControl();
        if ($sel === null) {
            return;
        }
        $vbType  = (string) ($sel['vbType'] ?? 'CommandButton');
        $caption = (string) ($sel['caption'] ?? '');
        $this->placeControl($vbType, $caption);
    }

    private function deleteSelectedControl(): void
    {
        if (method_exists($this->ide->designer, 'deleteSelected')) {
            $this->ide->designer->deleteSelected();
        } elseif (method_exists($this->ide->designer, 'removeSelected')) {
            $this->ide->designer->removeSelected();
        }
        $this->syncDesignerAndProperties();
    }

    private function jumpToSelectedControlEventCode(): void
    {
        $sel = $this->getSelectedControl();
        if ($sel === null) {
            return;
        }

        $this->ensureEventStub($sel);

        if ($this->ide->children->mdiCodeEditor !== 0) {
            AvisWinCtrl::mdiActivate($this->ide->docks->hwndMdiClient, $this->ide->children->mdiCodeEditor);
        }

        $name   = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($sel['name'] ?? 'Control1'));
        $vbType = (string) ($sel['vbType'] ?? 'CommandButton');
        $fnName = $name . ((strcasecmp($vbType, 'CommandButton') === 0 || strcasecmp($vbType, 'BUTTON') === 0) ? '_Click' : '_Change');

        $code = $this->workspaceHandler->getEditorText();
        $pos  = stripos($code, 'function ' . $fnName);
        if ($pos !== false && $this->ide->children->hwndRichCode !== 0) {
            AvisWin32::SetFocus($this->ide->children->hwndRichCode);
            AvisWin32::SendMessageA($this->ide->children->hwndRichCode, 0x00B1, $pos, $pos);
            AvisWin32::SendMessageA($this->ide->children->hwndRichCode, 0x00B7, 0, 0);
        }
    }

    private function applySelectedProperty(): void
    {
        $propName = $this->ide->docks->getSelectedPropertyName();
        $newVal   = AvisWinCtrl::getText($this->ide->docks->hwndPropVal, 2048);

        if (method_exists($this->ide->designer, 'updateSelectedProperty')) {
            $this->ide->designer->updateSelectedProperty($propName, $newVal);
        } elseif (method_exists($this->ide->designer, 'setSelectedProperty')) {
            $this->ide->designer->setSelectedProperty($propName, $newVal);
        }

        $this->syncDesignerAndProperties();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getSelectedControl(): ?array
    {
        $controls = method_exists($this->ide->designer, 'getControls')
            ? $this->ide->designer->getControls()
            : array();
        if (method_exists($this->ide->designer, 'getSelected')) {
            $sel = $this->ide->designer->getSelected();
            if (is_array($sel)) {
return $sel;
}
}
return !empty($controls) ? $controls[array_key_last($controls)] : null;
}
}