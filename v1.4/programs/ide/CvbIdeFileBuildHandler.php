<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Project Explorer, Save, Compile & Run Handler
 * Location: programs\ide\CvbIdeFileBuildHandler.php
 */
final class CvbIdeFileBuildHandler
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    public function handle(int $ctrlId, int $notify): bool
    {
        $hwndFrame = $this->ide->frameManager->hwndFrame;
        $docks     = $this->ide->docks;
        $children  = $this->ide->children;
        $designer  = $this->ide->designer;
        $explorer  = $this->ide->explorer;

        switch ($ctrlId) {
            case CvbIdeCommandRouter::menuConst('BTN_ADD_FILE'):
                $newName = trim(AvisWinCtrl::getText($docks->hwndNewFile, 256));
                if ($newName === '') {
                    $prompted = AvisDialog::inputBox(
                        $hwndFrame,
                        'New CVBPHP Module',
                        'Enter new file name (.avis or .php):',
                        'Module1.avis'
                    );
                    if ($prompted === null) {
                        return true;
                    }
                    $newName = trim($prompted);
                }
                $created = $explorer->addNewFile($newName);
                if ($created !== '') {
                    $content = AvisFio::readText($created);
                    $this->ide->activeFile = $created;
                    AvisRich::setText($children->hwndRichCode, $content);
                    AvisWinCtrl::setText($children->mdiCodeEditor, basename($created) . ' [Code]');
                    AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                    if (isset($this->ide->ctags)) {
                        $this->ide->ctags->refreshFromSource($content, basename($created), true);
                    }
                }
                return true;

            case CvbIdeCommandRouter::menuConst('BTN_REM_FILE'):
                $removed = $explorer->removeSelectedBuildFile();
                if ($removed !== '' && $this->ide->activeFile === $removed) {
                    $this->ide->activeFile = '';
                    AvisRich::setText($children->hwndRichCode, $this->ide->codeBuffer);
                    AvisWinCtrl::setText($children->mdiCodeEditor, 'Form1.cvbphp [Code]');
                    if (isset($this->ide->ctags)) {
                        $this->ide->ctags->refreshFromSource($this->ide->codeBuffer, 'Form1.cvbphp', true);
                    }
                }
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_REFRESH_TREE'):
                $explorer->refresh();
                return true;

            case CvbIdeDocks::TREE_FILES:
                if ($notify === 1 || $notify === 2) {
                    $file = $explorer->getSelectedFile();
                    if ($file !== '') {
                        $content = AvisFio::readText($file);
                        $this->ide->activeFile = $file;
                        AvisRich::setText($children->hwndRichCode, $content);
                        AvisWinCtrl::setText($children->mdiCodeEditor, basename($file) . ' [Code]');
                        AvisWinCtrl::mdiActivate($docks->hwndMdiClient, $children->mdiCodeEditor);
                        if (isset($this->ide->ctags)) {
                            $this->ide->ctags->refreshFromSource($content, basename($file), true);
                        }
                    }
                }
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_SAVE'):
                $text = AvisRich::getText($children->hwndRichCode, 65536);
                if ($this->ide->activeFile !== '') {
                    AvisFio::writeText($this->ide->activeFile, $text);
                    if (isset($this->ide->ctags)) {
                        $this->ide->ctags->refreshFromSource($text, basename($this->ide->activeFile), true);
                    }
                    $children->appendLog("[SAVE] Wrote {$this->ide->activeFile}\r\n");
                } else {
                    $this->ide->codeBuffer = $text;
                    $outAvis = $this->ide->buildsDir . '\\Form1.avis';
                    $designer->compileAvis($outAvis, $this->ide->codeBuffer);
                    $explorer->refresh();
                    if (isset($this->ide->ctags)) {
                        $this->ide->ctags->refreshFromSource($this->ide->codeBuffer, 'Form1.cvbphp', true);
                    }
                    $children->appendLog("[BUILD] Compiled {$outAvis}\r\n");
                }
                return true;

            case CvbIdeCommandRouter::menuConst('CMD_RUN'):
                if ($this->ide->activeFile === '') {
                    $this->ide->codeBuffer = AvisRich::getText($children->hwndRichCode, 65536);
                }
                $outAvis = $this->ide->buildsDir . '\\Form1.avis';
                $designer->compileAvis($outAvis, $this->ide->codeBuffer);
                $explorer->refresh();
                $children->appendLog("[RUN] Launching {$outAvis}\r\n");
                AvisWin32::ShellExecuteA(0, 'open', $outAvis, '', $this->ide->buildsDir, 1);
                return true;
        }

        return false;
    }
}
