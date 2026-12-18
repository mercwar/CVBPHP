<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '\\mods\\AvisDialog.php';

/**
 * CVBPHP v1.4 — Project Workspace & File Lifecycle Handler
 * Location: programs\ide\CvbIdeWorkspaceHandler.php
 */
final class CvbIdeWorkspaceHandler
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    public function handle(int $ctrlId, callable $onSyncDesigner): bool
    {
        switch ($ctrlId) {
            case CvbIdeDocks::BTN_CREATE_PROJECT:
            case CvbDesignerTreeDock::CTX_CREATE_PROJECT:
                $this->createProject($onSyncDesigner);
                return true;

            case CvbDesignerTreeDock::CTX_NEW_FILE:
                $this->newProjectFile($onSyncDesigner);
                return true;

            case CvbDesignerTreeDock::CTX_SAVE_FILE:
                $this->saveActiveFile($onSyncDesigner);
                return true;

            case CvbDesignerTreeDock::CTX_OPEN_FILE:
                $this->openSelectedTreeFile($onSyncDesigner);
                return true;

            case CvbDesignerTreeDock::CTX_DELETE_FILE:
                $this->deleteSelectedFile($onSyncDesigner);
                return true;

            case CvbDesignerTreeDock::CTX_CLEAR_HISTORY:
                $this->ide->docks->designerTree->clearHistory();
                $onSyncDesigner();
                return true;
        }

        return false;
    }

    public function createProject(callable $onSyncDesigner): void
    {
        $projName = AvisDialog::inputBox(
            $this->ide->frameManager->hwndFrame,
            'Create New Project',
            'Enter project folder name:',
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
        $onSyncDesigner();
    }

    public function newProjectFile(callable $onSyncDesigner): void
    {
        $fileName = AvisDialog::inputBox(
            $this->ide->frameManager->hwndFrame,
            'New Project File',
            'Enter file name (e.g. Form2.cvbphp or Helper.avis):',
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
        $onSyncDesigner();
    }

    public function saveActiveFile(callable $onSyncDesigner): void
    {
        $ws   = $this->ide->docks->designerTree->workspace;
        $code = $this->getEditorText();

        if ($ws->saveFile($ws->getActiveFilePath(), $code)) {
            AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Saved: ' . $ws->getActiveFilePath());
            $onSyncDesigner();
        }
    }

    public function openSelectedTreeFile(callable $onSyncDesigner): void
    {
        $tag  = $this->ide->docks->designerTree->getSelectedTag();
        $path = str_starts_with($tag, 'projfile:') ? substr($tag, 9)
              : (str_starts_with($tag, 'file:') ? substr($tag, 5) : '');

        if ($path === '' || !is_file($path)) {
            return;
        }

        $ws = $this->ide->docks->designerTree->workspace;
        if (strcasecmp($path, $ws->getActiveFilePath()) === 0) {
            return;
        }

        $code = $ws->loadFile($path);
        $this->setEditorText($code);
        $this->ide->docks->recordOpenedFile($path);
        $this->updateChildWindowTitles(basename($path));
        AvisWinCtrl::setText($this->ide->docks->hwndStatus, 'Opened: ' . basename($path));
        $onSyncDesigner();
    }

    public function deleteSelectedFile(callable $onSyncDesigner): void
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
            $onSyncDesigner();
        }
    }

    public function updateChildWindowTitles(string $fileName): void
    {
        if ($this->ide->children->mdiFormDesign !== 0) {
            AvisWinCtrl::setText($this->ide->children->mdiFormDesign, $fileName . ' [Design]');
        }
        if ($this->ide->children->mdiCodeEditor !== 0) {
            AvisWinCtrl::setText($this->ide->children->mdiCodeEditor, $fileName . ' [Code]');
        }
    }

    public function getEditorText(): string
    {
        $hEditor = $this->ide->children->hwndRichCode;
        return $hEditor !== 0 ? AvisRich::getText($hEditor) : '';
    }

    public function setEditorText(string $text): void
    {
        $hEditor = $this->ide->children->hwndRichCode;
        if ($hEditor !== 0) {
            AvisRich::setText($hEditor, $text);
        }
    }
}
