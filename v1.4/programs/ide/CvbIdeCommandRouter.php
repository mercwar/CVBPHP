<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbIdeEditorHandler.php';
require_once __DIR__ . '\\CvbIdeDesignerHandler.php';
require_once __DIR__ . '\\CvbIdeFileBuildHandler.php';
require_once __DIR__ . '\\CvbIdeConsoleNetHandler.php';

/**
 * CVBPHP v1.4 — Modular Command Router Dispatcher
 * Location: programs\ide\CvbIdeCommandRouter.php
 */
final class CvbIdeCommandRouter
{
    private CvbMdiIde $ide;
    private CvbIdeEditorHandler $editorHandler;
    private CvbIdeDesignerHandler $designerHandler;
    private CvbIdeFileBuildHandler $fileBuildHandler;
    private CvbIdeConsoleNetHandler $consoleNetHandler;

    public function __construct(CvbMdiIde $ide)
    {
        $this->ide               = $ide;
        $this->editorHandler     = new CvbIdeEditorHandler($ide);
        $this->designerHandler   = new CvbIdeDesignerHandler($ide);
        $this->fileBuildHandler  = new CvbIdeFileBuildHandler($ide);
        $this->consoleNetHandler = new CvbIdeConsoleNetHandler($ide);

        if ($ide->children->editorMenuBar !== null) {
            $ide->children->editorMenuBar->setCommandCallback(
                fn(int $cmdId) => $this->handleCommand($cmdId, 0)
            );
        }
    }

    public static function menuConst(string $name): int
    {
        $fqn = CvbIdeMenuBuilder::class . '::' . $name;
        return defined($fqn) ? (int) constant($fqn) : -999999;
    }

    public function placeControl(string $vbType, string $caption = ''): void
    {
        $this->designerHandler->placeControl($vbType, $caption);
    }

    /**
     * @param array<string, mixed> $control
     */
    public function ensureEventStub(array $control): void
    {
        $this->designerHandler->ensureEventStub($control);
    }

    public function handleCommand(int $ctrlId, int $notify): void
    {
        if ($this->editorHandler->handle($ctrlId, $notify)) {
            return;
        }

        // Open / focus the Multi-Tab WebView2 Browser MDI Child (CMD_WEB_PREVIEW = 1011)
        if ($ctrlId === CvbIdeMenuBuilder::CMD_WEB_PREVIEW) {
            $this->ide->children->openWebView($this->ide->docks->hwndMdiClient);
            return;
        }

        if ($this->ide->children->webViewChild->handleCommand($ctrlId, $notify)) {
            return;
        }

        $editorAliasMap = array(
            CvbCodeEditorMenuBar::CMD_FILE_SAVE     => self::menuConst('CMD_SAVE'),
            CvbCodeEditorMenuBar::CMD_BUILD_COMPILE => self::menuConst('CMD_SAVE'),
            CvbCodeEditorMenuBar::CMD_BUILD_RUN     => self::menuConst('CMD_RUN'),
        );
        if (isset($editorAliasMap[$ctrlId]) && $editorAliasMap[$ctrlId] !== -999999) {
            $ctrlId = $editorAliasMap[$ctrlId];
        }

        if ($this->designerHandler->handle($ctrlId, $notify)) {
            return;
        }
        if ($this->fileBuildHandler->handle($ctrlId, $notify)) {
            return;
        }
        $this->consoleNetHandler->handle($ctrlId);
    }
}
