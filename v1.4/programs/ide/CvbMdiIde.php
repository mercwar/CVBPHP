<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbCtagsNavigator.php';
require_once __DIR__ . '\\CvbIdeFrameManager.php';
require_once __DIR__ . '\\CvbIdeEventLoop.php';
require_once __DIR__ . '\\CvbIdeCommandRouter.php';
require_once __DIR__ . '\\CvbIdeWindowPlacement.php';

/**
 * CVBPHP v1.4 — Main MDI Studio IDE Coordinator
 * Location: programs\ide\CvbMdiIde.php
 */
final class CvbMdiIde
{
    public string $rootDir;
    public string $buildsDir;
public ?AvisSymbolBrowser $symbolBrowser = null;

    public CvbFormDesigner $designer;
    public CvbProjectExplorer $explorer;
    public CvbIdeDocks $docks;
    public CvbIdeMdiChildren $children;
    public CvbCtagsNavigator $ctags;

    public CvbIdeFrameManager $frameManager;
    public CvbIdeCommandRouter $commandRouter;
    public CvbIdeEventLoop $eventLoop;

    public string $codeBuffer = '';
    public string $activeFile = '';

    public function __construct(string $rootDir)
    {
        $this->rootDir   = rtrim($rootDir, "\\/");
        $this->buildsDir = $this->rootDir . '\\programs\\builds';
        AvisRoot::ensureDir($this->buildsDir);

        $this->designer = new CvbFormDesigner();
        $this->explorer = new CvbProjectExplorer($this->rootDir);
        $this->docks    = new CvbIdeDocks();
        $this->children = new CvbIdeMdiChildren($this->buildsDir);
        $this->ctags    = new CvbCtagsNavigator();

        $this->codeBuffer = <<<'PHP'
final class Form1
{
    public const APP_TITLE = 'CVBPHP v1.4';

    public function Form_Load(): void
    {
        // Runs automatically when Form1 opens
        AvisWinCtrl::setText($this->controls['txtTextbox1'], 'CVBPHP v1.4 Dark MDI Ready');
    }

    public function cmdRun1_Click(): void
    {
        AvisBox::show(self::APP_TITLE, 'Button clicked!');
    }
}
PHP;

        $this->frameManager  = new CvbIdeFrameManager($this);
        $this->commandRouter = new CvbIdeCommandRouter($this);
        $this->eventLoop     = new CvbIdeEventLoop($this);
    }

    public function run(): void
    {
        $winState = $this->frameManager->createAndShow();
        if ($winState === null) {
            return;
        }

        // Populate initial Ctags symbol tree from the editor buffer
        $this->ctags->refreshTree($this->docks->hwndCtagsTree, $this->codeBuffer, true);

        AvisConsole::start($this->rootDir, 0);
        AvisWs2::init();

        $pid = AvisConsole::getPid();
        $this->children->appendLog("=== CVBPHP v1.4 Studio Online | DOS PID: {$pid} | Ctags & Explorer Ready ===\r\n");

        $this->commandRouter->placeControl('TextBox', 'Hello CVBPHP!');
        $this->commandRouter->placeControl('CommandButton', 'Run Action');

        $this->frameManager->showInitialState((bool) $winState['maximized']);

        /* Restore saved MDI frame position, size & maximized state from HKCU Registry */
        CvbIdeWindowPlacement::restore($this->frameManager->hwndFrame);

        $this->eventLoop->run($winState);

        /* Save current MDI frame placement before cleanup */
        CvbIdeWindowPlacement::save($this->frameManager->hwndFrame);
        $this->frameManager->cleanup();
    }
}
