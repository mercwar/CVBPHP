<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — Win32 GUI Extension Symbol Browser (Powered by avis_winctrl.dll)
 * Location: programs\examples\symBrowser\AvisSymbolBrowser.php
 */
final class AvisSymbolBrowser
{
    private const APP_TITLE = 'AVIS / CVBPHP v1.4 — Ext CTags Loader & AI Batch Builder';

    // Control IDs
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

    // Standard Win32 Control Notification & Extra Style Flags
    private const CBN_SELCHANGE       = 1;
    private const LBN_SELCHANGE       = 1;
    private const LBN_DBLCLK          = 2;
    private const EN_CHANGE           = 0x0300;
    private const BN_CLICKED          = 0;

    private const LBS_NOTIFY          = 0x0001;
    private const WS_VSCROLL          = 0x00200000;
    private const WS_HSCROLL          = 0x00100000;
    private const ES_MULTILINE        = 0x0004;
    private const ES_AUTOVSCROLL      = 0x0040;
    private const ES_AUTOHSCROLL      = 0x0080;
    private const ES_READONLY         = 0x0800;

    private AvisSymbolIndexer $indexer;
    private AvisBatchBuilder $builder;

    /** @var array<int, array<string, mixed>> */
    private array $visibleSymbols = [];

    /** @var array<string, array<string, mixed>> */
    private array $selectedBatch = [];

    private int $hwndMain      = 0;
    private int $hwndModule    = 0;
    private int $hwndFilter    = 0;
    private int $hwndListAvail = 0;
    private int $hwndListBatch = 0;
    private int $hwndPreview   = 0;
    private int $hwndStatus    = 0;

    public function __construct(AvisSymbolIndexer $indexer, AvisBatchBuilder $builder)
    {
        AvisWin32::init();
        AvisWin32Controls::init();
        $this->indexer = $indexer;
        $this->builder = $builder;
    }

    public function run(): void
    {
        $this->indexer->scan();
        $this->builder->saveReferenceTableJson();

        $this->hwndMain = AvisWin32Controls::createWindow(
            0,
            0,
            self::APP_TITLE,
            70,
            50,
            1220,
            780
        );

        if ($this->hwndMain === 0) {
            AvisBox::report('AVIS Symbol Browser Error', 'AvisWinCtrl_CreateWindowA returned 0.');
            return;
        }

        $this->buildControls();
        $this->populateModuleCombo();
        $this->refreshAvailableList();
        $this->refreshBatchPreview();
        AvisWin32Controls::show($this->hwndMain, 5);

        while ((int) AvisWin32::IsWindow($this->hwndMain) !== 0) {
            $pumpStatus = AvisWin32Controls::pumpMessages(0, 64);
            if ($pumpStatus < 0) {
                break;
            }

            while (($cmd = AvisWin32Controls::popLastCommand($this->hwndMain)) !== null) {
                $this->handleCommand($cmd['ctrlId'], $cmd['notifyCode']);
            }

            AvisWin32::Sleep(10);
        }
    }

    private function buildControls(): void
    {
        AvisWin32Controls::createControl($this->hwndMain, 'STATIC', 0, 'Ext Module:', 14, 14, 85, 22);
        $this->hwndModule = AvisWin32Controls::createControl(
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

        AvisWin32Controls::createControl($this->hwndMain, 'STATIC', 0, 'Filter:', 360, 14, 45, 22);
        $this->hwndFilter = AvisWin32Controls::createControl(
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

        AvisWin32Controls::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_RESCAN, 'Rescan ctags.exe', 662, 10, 145, 26);
        AvisWin32Controls::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_SAVE_JSON, 'Save Table JSON', 816, 10, 145, 26);
        AvisWin32Controls::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_GEN_PHP, 'Emit Module .php', 970, 10, 155, 26);

        // Left Pane
        AvisWin32Controls::createControl($this->hwndMain, 'STATIC', 0, 'Available Ext Symbols (Double-click to add):', 14, 46, 390, 20);
        $this->hwndListAvail = AvisWin32Controls::createControl(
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

        // Center Action Buttons
        AvisWin32Controls::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_ADD_SEL, 'Add Symbol ->', 496, 110, 150, 30);
        AvisWin32Controls::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_ADD_MOD, 'Add Whole Module ->', 496, 150, 150, 30);
        AvisWin32Controls::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_CLEAR_CART, 'Clear Batch', 496, 200, 150, 30);
        AvisWin32Controls::createControl($this->hwndMain, 'BUTTON', self::ID_BTN_COPY_BATCH, 'Copy Batch for AI', 496, 250, 150, 34);

        // Right Pane
        AvisWin32Controls::createControl($this->hwndMain, 'STATIC', 0, 'Selected Batch Symbols (Double-click to remove):', 658, 46, 440, 20);
        $this->hwndListBatch = AvisWin32Controls::createControl(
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

        // Bottom Preview Pane
        AvisWin32Controls::createControl($this->hwndMain, 'STATIC', 0, 'C Header Prototype & Generated AI Batch Packet:', 14, 398, 460, 20);
        $this->hwndPreview = AvisWin32Controls::createControl(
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

        // Status Bar
        $this->hwndStatus = AvisWin32Controls::createControl($this->hwndMain, 'STATIC', self::ID_STATUS_LABEL, '', 14, 708, 1174, 22);
    }

    private function populateModuleCombo(): void
    {
        AvisWin32Controls::clearItems($this->hwndModule);
        AvisWin32Controls::addItem($this->hwndModule, '[ALL EXT MODULES]');

        foreach ($this->indexer->moduleNames as $modName) {
            $count = count($this->indexer->catalog[$modName]['symbols']);
            AvisWin32Controls::addItem($this->hwndModule, sprintf('%s (%d)', $modName, $count));
        }

        AvisWin32Controls::setSelIndex($this->hwndModule, 0);
    }

    private function refreshAvailableList(): void
    {
        AvisWin32Controls::clearItems($this->hwndListAvail);
        $this->visibleSymbols = [];

        $selIdx    = AvisWin32Controls::getSelIndex($this->hwndModule);
        $targetMod = ($selIdx > 0 && isset($this->indexer->moduleNames[$selIdx - 1])) ? $this->indexer->moduleNames[$selIdx - 1] : '';
        $filter    = strtolower(trim(AvisWin32Controls::getText($this->hwndFilter, 512)));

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
                AvisWin32Controls::addItem($this->hwndListAvail, $label);
            }
        }

        $status = sprintf(
            'Modules: %d | Indexed Symbols: %d | Showing: %d | Batch: %d | CTags: %s',
            count($this->indexer->moduleNames),
            $totalCatalogSymbols,
            count($this->visibleSymbols),
            count($this->selectedBatch),
            $this->indexer->usedCtags ? 'ACTIVE (ext\redist\dll\ctags.exe)' : 'FALLBACK PARSER'
        );
        AvisWin32Controls::setText($this->hwndStatus, $status);
    }

    private function refreshBatchList(): void
    {
        AvisWin32Controls::clearItems($this->hwndListBatch);
        foreach ($this->selectedBatch as $sym) {
            AvisWin32Controls::addItem($this->hwndListBatch, sprintf('[%-13s] %s', $sym['module'], $sym['name']));
        }
        $this->refreshBatchPreview();
    }

    private function refreshBatchPreview(): void
    {
        AvisWin32Controls::setText($this->hwndPreview, $this->builder->buildPromptPacket($this->selectedBatch));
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
$idx = AvisWin32Controls::getSelIndex($this->hwndListAvail);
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
AvisWin32Controls::setText($this->hwndPreview, $detail);
}
return;
}
if (($ctrlId === self::ID_LIST_SYMBOLS && $notify === self::LBN_DBLCLK) || ($ctrlId === self::ID_BTN_ADD_SEL && $notify === self::BN_CLICKED)) {
$idx = AvisWin32Controls::getSelIndex($this->hwndListAvail);
if ($idx >= 0 && isset($this->visibleSymbols[$idx])) {
$sym = $this->visibleSymbols[$idx];
$this->selectedBatch[$sym['module'] . '::' . $sym['name']] = $sym;
$this->refreshBatchList();
$this->refreshAvailableList();
}
return;
}
if ($ctrlId === self::ID_BTN_ADD_MOD && $notify === self::BN_CLICKED) {
$selIdx = AvisWin32Controls::getSelIndex($this->hwndModule);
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
$idx  = AvisWin32Controls::getSelIndex($this->hwndListBatch);
$keys = array_keys($this->selectedBatch);
if ($idx >= 0 && isset($keys[$idx])) {
unset($this->selectedBatch[$keys[$idx]]);
$this->refreshBatchList();
$this->refreshAvailableList();
}
return;
}
if ($ctrlId === self::ID_BTN_CLEAR_CART && $notify === self::BN_CLICKED) {
    $this->selectedBatch = [];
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
AvisBox::report('Reference Table Saved', "Saved CTags & header symbol table to:\r\n" . $jsonPath);
return;
}
if ($ctrlId === self::ID_BTN_GEN_PHP && $notify === self::BN_CLICKED) {
$selIdx = AvisWin32Controls::getSelIndex($this->hwndModule);
if ($selIdx > 0 && isset($this->indexer->moduleNames[$selIdx - 1])) {
$modName       = $this->indexer->moduleNames[$selIdx - 1];
$generatedPath = $this->builder->generatePhpWrapper($modName);
AvisBox::report('PHP Wrapper Generated', "Generated native CVBPHP wrapper:\r\n" . $generatedPath);
} else {
AvisBox::report('Select a Module First', 'Choose a specific module in the top-left dropdown before clicking Emit Module .php.');
}
return;
}
if ($ctrlId === self::ID_BTN_COPY_BATCH && $notify === self::BN_CLICKED) {
$packet = $this->builder->buildPromptPacket($this->selectedBatch);
if ($this->builder->copyToClipboard($this->hwndMain, $packet)) {
AvisBox::report(
'Batch Copied to Clipboard',
sprintf(
"Copied %d selected symbols with C header prototypes to clipboard.\r\nPaste directly into chat to generate your next AVIS / CVBPHP v1.4 script.",
count($this->selectedBatch)
)
);
}
}
}
}