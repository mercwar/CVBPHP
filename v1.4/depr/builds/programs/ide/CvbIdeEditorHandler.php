<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Code Editor Menu & Search Handler
 * Location: programs\ide\CvbIdeEditorHandler.php
 */
final class CvbIdeEditorHandler
{
    private CvbMdiIde $ide;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide = $ide;
    }

    public function handle(int $ctrlId, int $notify): bool
    {
        $hwndFrame = $this->ide->frameManager->hwndFrame;
        $children  = $this->ide->children;

        if ($children->editorMenuBar !== null && $children->editorMenuBar->handleCommand($ctrlId)) {
            return true;
        }

        if ($ctrlId === CvbCtagsNavigator::TREE_CTAGS) {
            if (isset($this->ide->ctags)) {
                $this->ide->ctags->jumpToSelected($children->hwndRichCode);
            }
            return true;
        }

        switch ($ctrlId) {
            case CvbCodeEditorMenuBar::CMD_FILE_RELOAD:
                if ($this->ide->activeFile !== '' && is_file($this->ide->activeFile)) {
                    $content = AvisFio::readText($this->ide->activeFile);
                    AvisRich::setText($children->hwndRichCode, $content);
                    if (isset($this->ide->ctags)) {
                        $this->ide->ctags->refreshFromSource($content, basename($this->ide->activeFile), true);
                    }
                    $children->appendLog("[RELOAD] Reloaded {$this->ide->activeFile}\r\n");
                } else {
                    AvisRich::setText($children->hwndRichCode, $this->ide->codeBuffer);
                    if (isset($this->ide->ctags)) {
                        $this->ide->ctags->refreshFromSource($this->ide->codeBuffer, 'Form1.cvbphp', true);
                    }
                    $children->appendLog("[RELOAD] Restored Form1 code buffer\r\n");
                }
                return true;

            case CvbCodeEditorMenuBar::CMD_EDIT_FORMAT:
                $src        = AvisRich::getText($children->hwndRichCode, 65536);
                $normalized = preg_replace("/\r\n|\r|\n/", "\r\n", rtrim($src)) . "\r\n";
                AvisRich::setText($children->hwndRichCode, $normalized);
                if (isset($this->ide->ctags)) {
                    $title = $this->ide->activeFile !== '' ? basename($this->ide->activeFile) : 'Form1.cvbphp';
                    $this->ide->ctags->refreshFromSource($normalized, $title, true);
                }
                $children->appendLog("[FORMAT] Normalized line endings in editor\r\n");
                return true;

            case CvbCodeEditorMenuBar::CMD_SEARCH_FIND:
                $needle = AvisDialog::inputBox($hwndFrame, 'Find in Code', 'Enter text to find:', '');
                if ($needle !== null && $needle !== '') {
                    $src = AvisRich::getText($children->hwndRichCode, 65536);
                    $pos = stripos($src, $needle);
                    if ($pos !== false) {
                        AvisWin32::SendMessageA($children->hwndRichCode, 0x00B1, $pos, $pos + strlen($needle));
                        AvisWin32::SendMessageA($children->hwndRichCode, 0x00B7, 0, 0);
                    } else {
                        AvisBox::show('Find in Code', "Text not found: {$needle}");
                    }
                }
                return true;

            case CvbCodeEditorMenuBar::CMD_SEARCH_GOTO_LINE:
                $lineInput = AvisDialog::inputBox($hwndFrame, 'Go To Line', 'Enter line number:', '1');
                if ($lineInput !== null && is_numeric(trim($lineInput))) {
                    $targetLine = max(1, (int) trim($lineInput));
                    $src        = AvisRich::getText($children->hwndRichCode, 65536);
                    $lines      = preg_split('/\r\n|\r|\n/', $src);
                    if (!is_array($lines)) {
                        $lines = array();
                    }
                    $offset = 0;
                    $limit  = min($targetLine - 1, count($lines));
                    for ($i = 0; $i < $limit; $i++) {
                        $offset += strlen($lines[$i]) + 2;
                    }
                    AvisWin32::SendMessageA($children->hwndRichCode, 0x00B1, $offset, $offset);
                    AvisWin32::SendMessageA($children->hwndRichCode, 0x00B7, 0, 0);
                }
                return true;
        }

        return false;
    }
}
