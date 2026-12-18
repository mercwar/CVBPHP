<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Form Designer, Project Workspace & Event-Stub Handler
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

        // Create Project Folder (+ Project button or Context Menu)
        if ($ctrlId === CvbIdeDocks::BTN_CREATE_PROJECT
            || $ctrlId === CvbDesignerTreeDock::CTX_CREATE_PROJECT) {
            $this->handleCreateProject();
            return true;
        }

        // Context Menu: New File in Project
        if ($ctrlId === CvbDesignerTreeDock::CTX_NEW_FILE) {
            $this->handleNewProjectFile();
            return true;
        }

        // Context Menu: Save Active File
        if ($ctrlId === CvbDesignerTreeDock::CTX_SAVE_FILE) {
            $this->handleSaveActiveFile();
            return true;
        }

        // Context Menu: Delete Selected File
        if ($ctrlId === CvbDesignerTreeDock::CTX_DELETE_FILE) {
            $this->handleDeleteSelectedFile();
            return true;
        }

        // Context Menu: Delete Selected Control
        if ($ctrlId === CvbDesignerTreeDock::CTX_DELETE_CTRL) {
            $this->handleDeleteSelectedControl();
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
    public function ensureEventStub(array $control): void
    {
        $name   = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($control['name'] ?? 'Control1'));
        $vbType = (string) ($control['vbType'] ?? 'CommandButton');

        $eventSuffix = (strcasecmp($vbType, 'CommandButton') === 0 || strcasecmp($vbType, 'BUTTON') === 0)
            ? '_Click'
            : '_Change';
        $fnName = $name . $eventSuffix;
        $code   = $this->getEditorText();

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

    private function handleCreateProject(): void
    {
        $projName = AvisDialog::inputBox(
            $this->ide->frameManager->hwndFrame,
            'Create Project',
            'Project folder name:',
            'MyProject1'
        );
        if ($projName === null || trim($projName) === '') {
            return;
        }

        $ws          = $this->ide->docks->designerTree->workspace;
        $startupFile = $ws->openOrCreateProject($projName);
        $code        = $ws->loadFile($startupFile);

        $this->setEditorText($code);
        $this->ide->docks->recordOpenedFile($startupFile);
        $this->updateChildWindowTitles(basename($startupFile));
        AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Project Created: ' . $ws->getProjectDir());
        $this->syncDesignerAndProperties();
    }

    private function handleNewProjectFile(): void
    {
        $fileName = AvisDialog::inputBox(
            $this->ide->frameManager->hwndFrame,
            'New Project File',
            'File name (e.g. Form2.cvbphp or Helper.avis):',
            'Form2.cvbphp'
        );
        if ($fileName === null || trim($fileName) === '') {
            return;
        }

        $ws      = $this->ide->docks->designerTree->workspace;
        $newPath = $ws->createNewFile($fileName);
        $code    = $ws->loadFile($newPath);

        $this->setEditorText($code);
        $this->ide->docks->recordOpenedFile($newPath);
        $this->updateChildWindowTitles(basename($newPath));
        AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Created File: ' . $newPath);
        $this->syncDesignerAndProperties();
    }

    private function handleSaveActiveFile(): void
    {
        $ws   = $this->ide->docks->designerTree->workspace;
        $code = $this->getEditorText();

        if ($ws->saveFile($ws->getActiveFilePath(), $code)) {
            AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Saved: ' . $ws->getActiveFilePath());
            $this->syncDesignerAndProperties();
        }
    }

    private function handleDeleteSelectedFile(): void
    {
        $tag  = $this->ide->docks->designerTree->getSelectedTag();
        $path = str_starts_with($tag, 'projfile:') ? substr($tag, 9)
              : (str_starts_with($tag, 'file:') ? substr($tag, 5) : '');

        if ($path === '') {
            return;
        }

        $ws = $this->ide->docks->designerTree->workspace;
        if ($ws->deleteFile($path)) {
            $nextFile = $ws->getActiveFilePath();
            $this->setEditorText($nextFile !== '' ? $ws->loadFile($nextFile) : '');
            $this->updateChildWindowTitles($nextFile !== '' ? basename($nextFile) : 'Form1.cvbphp');
            AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Deleted: ' . basename($path));
            $this->syncDesignerAndProperties();
        }
    }

    private function handleDeleteSelectedControl(): void
    {
        if (method_exists($this->ide->designer, 'deleteSelected')) {
            $this->ide->designer->deleteSelected();
        } elseif (method_exists($this->ide->designer, 'removeSelected')) {
            $this->ide->designer->removeSelected();
        }
        $this->syncDesignerAndProperties();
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

    private function syncDesignerAndProperties(): void
    {
        $hwndCanvas = $this->ide->children->mdiFormDesign;
        if ($hwndCanvas !== 0) {
            AvisWin32::InvalidateRect($hwndCanvas, 0, true);
            AvisWin32::UpdateWindow($hwndCanvas);
        }

        $controls = method_exists($this->ide->designer, 'getControls')
            ? $this->ide->designer->getControls()
            : array();
        $selected = method_exists($this->ide->designer, 'getSelected')
            ? $this->ide->designer->getSelected()
            : (!empty($controls) ? $controls[array_key_last($controls)] : null);

        $this->ide->docks->refreshControls($controls, $selected);
    }

    private function updateChildWindowTitles(string $fileName): void
    {
        if ($this->ide->children->mdiFormDesign !== 0) {
            AvisWinCtrl::setText($this->ide->children->mdiFormDesign, $fileName . ' [Design]');
        }
        if ($this->ide->children->mdiCodeEditor !== 0) {
            AvisWinCtrl::setText($this->ide->children->mdiCodeEditor, $fileName . ' [Code]');
        }
    }

    private function getEditorText(): string
    {
        $hEditor = $this->ide->children->hwndRichCode;
        return $hEditor !== 0 ? AvisRich::getText($hEditor) : '';
    }

    private function setEditorText(string $text): void
    {
        $hEditor = $this->ide->children->hwndRichCode;
        if ($hEditor !== 0) {
            AvisRich::setText($hEditor, $text);
        }
    }
}
