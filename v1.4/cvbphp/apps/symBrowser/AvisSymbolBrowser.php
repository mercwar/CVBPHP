<?php
declare(strict_types=1);

require_once __DIR__ . '/../mods/AvisMods.php';
require_once __DIR__ . '/AvisSymbolIndexer.php';
require_once __DIR__ . '/AvisBatchBuilder.php';

/**
 * AVIS / CVBPHP v1.4 — Extension Symbol Browser (MDI Child inside IDE or Standalone Window)
 * Location: programs\examples\symBrowser\AvisSymbolBrowser.php
 */
final class AvisSymbolBrowser
{
    private const APP_TITLE = 'Ext CTags Loader & AI Batch Builder';

    // Control & Menu Command IDs
    private const ID_COMBO_MODULE   = 1001;
    private const ID_EDIT_FILTER    = 1002;
    private const ID_BTN_RESCAN     = 1003;
    private const ID_BTN_ADD_SEL    = 1004;
    private const ID_BTN_ADD_MOD    = 1005;
    private const ID_BTN_CLEAR_CART = 1006;
    private const ID_BTN_COPY_BATCH = 1007;
    private const ID_BTN_SAVE_JSON  = 1008;
    private const ID_BTN_GEN_PHP    = 1009;
    private const ID_LIST_SYMBOLS   = 1010;
    private const ID_LIST_SELECTED  = 1011;
    private const ID_EDIT_PREVIEW   = 1012;
    private const ID_STATUS_LABEL   = 1013;
    private const ID_MENU_EXIT      = 1014;
    private const ID_MENU_ABOUT     = 1015;

    // Notifications & Styles
    private const CBN_SELCHANGE     = 1;
    private const LBN_SELCHANGE     = 1;
    private const LBN_DBLCLK        = 2;
    private const EN_CHANGE         = 0x0300;
    private const BN_CLICKED        = 0;

    private const LBS_NOTIFY        = 0x0001;
    private const WS_VSCROLL        = 0x00200000;
    private const WS_HSCROLL        = 0x00100000;
    private const ES_MULTILINE      = 0x0004;
    private const ES_AUTOVSCROLL    = 0x0040;
    private const ES_AUTOHSCROLL    = 0x0080;
    private const ES_READONLY       = 0x0800;

    private AvisSymbolIndexer $indexer;
    private AvisBatchBuilder $builder;

    /** @var array<int, array<string, mixed>> */
    private array $visibleSymbols = array();

    /** @var array<string, array<string, mixed>> */
    private array $selectedBatch = array();

    public int $hwndMain       = 0;
    private int $hwndMdiClient = 0;
    private int $hMenuBar      = 0;
    private int $hwndModule    = 0;
    private int $hwndFilter    = 0;
    private int $hwndListAvail = 0;
    private int $hwndListBatch = 0;
    private int $hwndPreview   = 0;
    private int $hwndStatus    = 0;

    public function __construct(AvisSymbolIndexer $indexer, AvisBatchBuilder $builder, int $hwndMdiClient = 0)
    {
        AvisWinCtrl::init();
        $this->indexer       = $indexer;
        $this->builder       = $builder;
        $this->hwndMdiClient = $hwndMdiClient;
    }

    /**
     * Opens inside the IDE MDI client when $hwndMdiClient != 0, or as a standalone window otherwise.
     */
    public function open(): bool
    {
        if ($this->isOpen()) {
            AvisWinCtrl::show($this->hwndMain, 9);
            if ($this->hwndMdiClient !== 0) {
                AvisWin32::SendMessageA($this->hwndMdiClient, 0x0222, $this->hwndMain, 0);
            } else {
                AvisCore::call('user32.dll', 'SetForegroundWindow', $this->hwndMain);
            }
            return true;
        }

        $this->indexer->scan();
        $this->builder->saveReferenceTableJson();

        if ($this->hwndMdiClient !== 0 && method_exists('AvisWinCtrl', 'createMdiChild')) {
            $this->hwndMain = (int) AvisWinCtrl::createMdiChild(
                $this->hwndMdiClient,
                self::APP_TITLE,
                40,
                30,
                1220,
                780,
                true
            );
        } else {
            $this->hwndMain = (int) AvisWinCtrl::createWindow('AVIS / CVBPHP v1.4 — ' . self::APP_TITLE, 70, 50, 1220, 800);
        }


        if ($this->hwndMain === 0) {
            AvisBox::show('AVIS Symbol Browser Error', 'Failed to create Symbol Browser window.');
            return false;
        }

        if ($this->hwndMdiClient === 0) {
            $this->buildMenuBar();
        }

        $this->buildControls();
        $this->populateModuleCombo();
        $this->refreshAvailableList();
        $this->refreshBatchPreview();

        AvisWinCtrl::show($this->hwndMain, 5);
        AvisWin32::InvalidateRect($this->hwndMain, 0, 1);
        AvisWin32::UpdateWindow($this->hwndMain);

        return true;
    }

    public function isOpen(): bool
    {
        return $this->hwndMain !== 0 && (int) AvisWin32::IsWindow($this->hwndMain) !== 0;
    }

    /**
     * Non-blocking per-frame poll called by CvbIdeEventLoop::run().
     */
    public function tick(): bool
    {
        if ($this->hwndMain === 0) {
            return false;
        }

        if ((int) AvisWin32::IsWindow($this->hwndMain) === 0) {
            if ($this->hMenuBar !== 0) {
                AvisMenu::destroy($this->hMenuBar);
                $this->hMenuBar = 0;
            }
            $this->hwndMain = 0;
            return false;
        }

        while (($cmd = AvisWinCtrl::popCommand($this->hwndMain)) !== null) {
            $this->handleCommand((int) $cmd['ctrlId'], (int) $cmd['notifyCode']);
        }

        return true;
    }

    public function run(bool $nonBlocking = false): void
    {
        if (!$this->open()) {
            return;
        }

        if ($nonBlocking || $this->hwndMdiClient !== 0) {
            return;
        }

        while ($this->tick()) {
            if (AvisWinCtrl::pumpMessages(0, 64) < 0) {
                break;
            }
            AvisWin32::Sleep(10);
        }
    }

    private function buildMenuBar(): void
    {
        if (!AvisMenu::init()) {
            return;
        }

        $this->hMenuBar = AvisMenu::createBar();
        if ($this->hMenuBar === 0) {
            return;
        }

        $mFile = AvisMenu::createPopup();
        AvisMenu::addItem($mFile, self::ID_BTN_RESCAN, "&Rescan ctags.exe\tF5");
        AvisMenu::addItem($mFile, self::ID_BTN_SAVE_JSON, "&Save Reference Table JSON\tCtrl+S");
        AvisMenu::addSeparator($mFile);
        AvisMenu::addItem($mFile, self::ID_MENU_EXIT, "E&xit\tAlt+F4");
        AvisMenu::addSubMenu($this->hMenuBar, $mFile, '&File');

        $mBatch = AvisMenu::createPopup();
        AvisMenu::addItem($mBatch, self::ID_BTN_ADD_SEL, 'Add &Selected Symbol');
        AvisMenu::addItem($mBatch, self::ID_BTN_ADD_MOD, 'Add &Whole Active Module');
        AvisMenu::addSeparator($mBatch);
        AvisMenu::addItem($mBatch, self::ID_BTN_COPY_BATCH, "&Copy Batch Packet for AI\tCtrl+B");
        AvisMenu::addItem($mBatch, self::ID_BTN_CLEAR_CART, 'C&lear Batch');
        AvisMenu::addSubMenu($this->hMenuBar, $mBatch, '&Batch');

        $mGen = AvisMenu::createPopup();
        AvisMenu::addItem($mGen, self::ID_BTN_GEN_PHP, '&Emit PHP Class Mod (.php)');
        AvisMenu::addSubMenu($this->hMenuBar, $mGen, '&Generate');

        $mHelp = AvisMenu::createPopup();
        AvisMenu::addItem($mHelp, self::ID_MENU_ABOUT, '&About Symbol Browser');
        AvisMenu::addSubMenu($this->hMenuBar, $mHelp, '&Help');

        AvisMenu::attachToWindow($this->hwndMain, $this->hMenuBar);
        AvisMenu::redrawBar($this->hwndMain);
    }

    private function buildControls(): void
    {
        AvisWinCtrl::createControl($this->hwndMain, 'STATIC', 0, 'Ext Module:', 14, 14, 85, 22);
        $this->hwndModule = AvisWinCtrl::createControl(
            $this->hwndMain,
            'COMBOBOX',
            self::ID_COMBO_MODULE,
            '',
            102,
            11,
            245,
            300,
            self::WS_VSCROLL
        );

        AvisWinCtrl::createControl($this->hwndMain, 'STATIC', 0, 'Filter:', 360, 14, 45, 22);
        $this->hwndFilter = AvisWinCtrl::createControl(
            $this->hwndMain,
            'EDIT',
            self::ID_EDIT_FILTER,
            '',
            408,
            11,
            240,
            24,
            self::ES_AUTOHSCROLL
        );

        AvisWinCtrl::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_RESCAN, 'Rescan ctags.exe', 662, 10, 145, 26);
        AvisWinCtrl::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_SAVE_JSON, 'Save Table JSON', 816, 10, 145, 26);
        AvisWinCtrl::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_GEN_PHP, 'Emit Module .php', 970, 10, 155, 26);

        AvisWinCtrl::createControl($this->hwndMain, 'STATIC', 0, 'Available Ext Symbols (Double-click to add):', 14, 46, 390, 20);
        $this->hwndListAvail = AvisWinCtrl::createControl(
            $this->hwndMain,
            'LISTBOX',
            self::ID_LIST_SYMBOLS,
            '',
            14,
            68,
            470,
            320,
            self::LBS_NOTIFY | self::WS_VSCROLL | self::WS_HSCROLL
        );

        AvisWinCtrl::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_ADD_SEL, 'Add Symbol ->', 496, 110, 150, 30);
        AvisWinCtrl::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_ADD_MOD, 'Add Whole Module ->', 496, 150, 150, 30);
        AvisWinCtrl::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_CLEAR_CART, 'Clear Batch', 496, 200, 150, 30);
        AvisWinCtrl::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_COPY_BATCH, 'Copy Batch for AI', 496, 250, 150, 34);

        AvisWinCtrl::createControl($this->hwndMain, 'STATIC', 0, 'Selected Batch Symbols (Double-click to remove):', 658, 46, 440, 20);
        $this->hwndListBatch = AvisWinCtrl::createControl(
            $this->hwndMain,
            'LISTBOX',
            self::ID_LIST_SELECTED,
            '',
            658,
            68,
            530,
            320,
            self::LBS_NOTIFY | self::WS_VSCROLL | self::WS_HSCROLL
        );

        AvisWinCtrl::createControl($this->hwndMain, 'STATIC', 0, 'C Header Prototype & Generated AI Batch Packet:', 14, 398, 460, 20);
        $this->hwndPreview = AvisWinCtrl::createControl(
            $this->hwndMain,
            'EDIT',
            self::ID_EDIT_PREVIEW,
            '',
            14,
            420,
            1174,
            280,
self::ES_MULTILINE | self::ES_AUTOVSCROLL | self::ES_AUTOHSCROLL | self::ES_READONLY | self::WS_VSCROLL | self::WS_HSCROLL
);
$this->hwndStatus = AvisWinCtrl::createControl($this->hwndMain, 'STATIC', self::ID_STATUS_LABEL, '', 14, 708, 1174, 22);
}
private function populateModuleCombo(): void
{
AvisWinCtrl::clearItems($this->hwndModule);
AvisWinCtrl::addItem($this->hwndModule, '[ALL EXT MODULES]');
foreach ($this->indexer->moduleNames as $modName) {
$count = count($this->indexer->catalog[$modName]['symbols']);
AvisWinCtrl::addItem($this->hwndModule, sprintf('%s (%d)', $modName, $count));
}
AvisWinCtrl::setSelIndex($this->hwndModule, 0);
}
private function refreshAvailableList(): void
{
AvisWinCtrl::clearItems($this->hwndListAvail);
$this->visibleSymbols = array();
$selIdx    = AvisWinCtrl::getSelIndex($this->hwndModule);
$targetMod = ($selIdx > 0 && isset($this->indexer->moduleNames[$selIdx - 1])) ? $this->indexer->moduleNames[$selIdx - 1] : '';
$filter    = strtolower(trim(AvisWinCtrl::getText($this->hwndFilter, 512)));
$totalCatalogSymbols = 0;
foreach ($this->indexer->catalog as $modName => $modData) {
$totalCatalogSymbols += count($modData['symbols']);
if ($targetMod !== '' && $modName !== $targetMod) {
continue;
}
foreach ($modData['symbols'] as $sym) {
if ($filter !== '' && !str_contains(strtolower($sym['name']), $filter) && !str_contains(strtolower($sym['signature']), $filter)) {
continue;
}
$this->visibleSymbols[] = $sym;
$label = sprintf('[%-13s] %-28s | %s', $sym['module'], $sym['name'], $sym['signature']);
AvisWinCtrl::addItem($this->hwndListAvail, $label);
}
}
$status = sprintf(
'Modules: %d | Indexed: %d | Showing: %d | Batch: %d | CTags: %s',
count($this->indexer->moduleNames),
$totalCatalogSymbols,
count($this->visibleSymbols),
count($this->selectedBatch),
$this->indexer->usedCtags ? 'ACTIVE' : 'FALLBACK'
);
AvisWinCtrl::setText($this->hwndStatus, $status);
}
private function refreshBatchList(): void
{
AvisWinCtrl::clearItems($this->hwndListBatch);
foreach ($this->selectedBatch as $sym) {
AvisWinCtrl::addItem($this->hwndListBatch, sprintf('[%-13s] %s', $sym['module'], $sym['name']));
}
$this->refreshBatchPreview();
}
private function refreshBatchPreview(): void
{
AvisWinCtrl::setText($this->hwndPreview, $this->builder->buildPromptPacket($this->selectedBatch));
}
private function handleCommand(int $ctrlId, int $notify): void
{
if ($ctrlId === self::ID_COMBO_MODULE && $notify === self::CBN_SELCHANGE) {
$this->refreshAvailableList();
return;
}
if ($ctrlId === self::ID_EDIT_FILTER && $notify === self::EN_CHANGE) {
$this->refreshAvailableList();
return;
}
if ($ctrlId === self::ID_LIST_SYMBOLS && $notify === self::LBN_SELCHANGE) {
$idx = AvisWinCtrl::getSelIndex($this->hwndListAvail);
if ($idx >= 0 && isset($this->visibleSymbols[$idx])) {
$sym    = $this->visibleSymbols[$idx];
$detail = sprintf(
"Symbol    : %s\r\nModule    : %s (%s)\r\nHeader    : %s (Line %d)\r\nKind      : %s\r\nSignature : %s\r\n\r\n--- Current AI Batch Packet ---\r\n%s",
$sym['name'],
$sym['module'],
$sym['dll'],
$sym['header'],
$sym['line'],
$sym['kind'],
$sym['signature'],
$this->builder->buildPromptPacket($this->selectedBatch)
);
AvisWinCtrl::setText($this->hwndPreview, $detail);
}
return;
}
if (($ctrlId === self::ID_LIST_SYMBOLS && $notify === self::LBN_DBLCLK) || ($ctrlId === self::ID_BTN_ADD_SEL && $notify === self::BN_CLICKED)) {
$idx = AvisWinCtrl::getSelIndex($this->hwndListAvail);
if ($idx >= 0 && isset($this->visibleSymbols[$idx])) {
$sym = $this->visibleSymbols[$idx];
$this->selectedBatch[$sym['module'] . '::' . $sym['name']] = $sym;
$this->refreshBatchList();
$this->refreshAvailableList();
}
return;
}
if ($ctrlId === self::ID_BTN_ADD_MOD && $notify === self::BN_CLICKED) {
$selIdx = AvisWinCtrl::getSelIndex($this->hwndModule);
if ($selIdx > 0 && isset($this->indexer->moduleNames[$selIdx - 1])) {
$modName = $this->indexer->moduleNames[$selIdx - 1];
foreach ($this->indexer->catalog[$modName]['symbols'] as $sym) {
$this->selectedBatch[$sym['module'] . '::' . $sym['name']] = $sym;
}
$this->refreshBatchList();
$this->refreshAvailableList();
}
return;
}
if ($ctrlId === self::ID_LIST_SELECTED && $notify === self::LBN_DBLCLK) {
$idx  = AvisWinCtrl::getSelIndex($this->hwndListBatch);
$keys = array_keys($this->selectedBatch);
if ($idx >= 0 && isset($keys[$idx])) {
unset($this->selectedBatch[$keys[$idx]]);
$this->refreshBatchList();
$this->refreshAvailableList();
}
return;
}
if ($ctrlId === self::ID_BTN_CLEAR_CART && $notify === self::BN_CLICKED) {
$this->selectedBatch = array();
$this->refreshBatchList();
$this->refreshAvailableList();
return;
}
if ($ctrlId === self::ID_BTN_RESCAN && $notify === self::BN_CLICKED) {
$this->indexer->scan();
$this->populateModuleCombo();
$this->refreshAvailableList();
return;
}
if ($ctrlId === self::ID_BTN_SAVE_JSON && $notify === self::BN_CLICKED) {
$jsonPath = $this->builder->saveReferenceTableJson();
AvisWinCtrl::setText($this->hwndStatus, 'Saved JSON reference table: ' . $jsonPath);
return;
}
if ($ctrlId === self::ID_BTN_GEN_PHP && $notify === self::BN_CLICKED) {
$selIdx = AvisWinCtrl::getSelIndex($this->hwndModule);
if ($selIdx > 0 && isset($this->indexer->moduleNames[$selIdx - 1])) {
$modName       = $this->indexer->moduleNames[$selIdx - 1];
$generatedPath = $this->builder->generatePhpWrapper($modName);
AvisWinCtrl::setText($this->hwndStatus, 'Generated native CVBPHP wrapper: ' . $generatedPath);
} else {
AvisWinCtrl::setText($this->hwndStatus, 'Select a specific module in the top-left dropdown before emitting a .php wrapper.');
}
return;
}
if ($ctrlId === self::ID_BTN_COPY_BATCH && $notify === self::BN_CLICKED) {
$packet = $this->builder->buildPromptPacket($this->selectedBatch);
$this->builder->copyToClipboard($this->hwndMain, $packet);
AvisWinCtrl::setText(
$this->hwndStatus,
sprintf('COPIED %d SYMBOLS TO CLIPBOARD — Ready to Ctrl+V!', count($this->selectedBatch))
);
return;
}
if ($ctrlId === self::ID_MENU_ABOUT && $notify === self::BN_CLICKED) {
AvisWinCtrl::setText($this->hwndStatus, 'AVIS / CVBPHP v1.4 CTags Symbol Browser');
return;
}
if ($ctrlId === self::ID_MENU_EXIT && $notify === self::BN_CLICKED) {
AvisWinCtrl::destroy($this->hwndMain);
}
}
}