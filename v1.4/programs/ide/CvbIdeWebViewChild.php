<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbBrowserProfile.php';

/**
 * CVBPHP v1.4 — Multi-Tab WebView2 Browser MDI Child + Address Dropdown + Bookmarks Bar
 * Location: programs\ide\CvbIdeWebViewChild.php
 */
final class CvbIdeWebViewChild
{
    // Tab Bar Controls
    public const BTN_TAB_BASE      = 5110; // 5110..5117 (up to 8 tabs)
    public const MAX_TABS          = 8;
    public const BTN_NEW_TAB       = 5120;
    public const BTN_CLOSE_TAB     = 5121;
    public const BTN_NEW_WINDOW    = 5122;

    // Navigation & Address Dropdown Controls
    public const BTN_WV2_BACK      = 5130;
    public const BTN_WV2_FORWARD   = 5131;
    public const BTN_WV2_RELOAD    = 5132;
    public const BTN_WV2_HOME      = 5133;
    public const BTN_WV2_SET_HOME  = 5134;
    public const COMBO_WV2_URL     = 5135;
    public const BTN_WV2_GO        = 5136;
    public const BTN_ADD_BOOKMARK  = 5137;

    // Bookmarks Bar Controls
    public const BTN_BM_BASE       = 5150; // 5150..5157 (up to 8 quick bookmark buttons)
    public const MAX_BM_BUTTONS    = 8;
    public const BTN_BM_MENU       = 5160;

    public int $mdiWebView       = 0;
    public int $hWv2View         = 0;

    public int $hwndBtnNewTab    = 0;
    public int $hwndBtnCloseTab  = 0;
    public int $hwndBtnNewWin    = 0;

    public int $hwndBtnBack      = 0;
    public int $hwndBtnForward   = 0;
    public int $hwndBtnReload    = 0;
    public int $hwndBtnHome      = 0;
    public int $hwndBtnSetHome   = 0;
    public int $hwndComboUrl     = 0;
    public int $hwndBtnGo        = 0;
    public int $hwndBtnAddBm     = 0;
    public int $hwndBtnBmMenu    = 0;

    /** @var array<int, int> */
    private array $tabButtons = array();

    /** @var array<int, int> */
    private array $bmButtons = array();

    /**
     * @var array<int, array{
     *   title: string,
     *   url: string,
     *   isHome: bool,
     *   history: string[],
     *   histPos: int
     * }>
     */
    private array $tabs = array();
    private int $activeTab = 0;

    /** @var array<int, array{hwndWin: int, hWv2: int}> */
    private array $extraWindows = array();

    private CvbBrowserProfile $profile;
    private string $buildsDir;
    private int $lastCw = -1;
    private int $lastCh = -1;

    public function __construct(string $buildsDir)
    {
        $this->buildsDir = $buildsDir;
        $this->profile   = new CvbBrowserProfile($buildsDir);
    }

    public function open(int $hwndMdiClient): void
    {
        if ($this->mdiWebView !== 0 && (int) AvisWin32::IsWindow($this->mdiWebView) !== 0) {
            AvisWinCtrl::mdiActivate($hwndMdiClient, $this->mdiWebView);
            $this->resize(true);
            return;
        }

        $this->mdiWebView = AvisWinCtrl::createMdiChild($hwndMdiClient, 'WebView2 Tabbed Browser', 60, 40, 820, 520, true);
        if ($this->mdiWebView === 0) {
            return;
        }
        CvbIdeMdiChildren::enableClipChildren($this->mdiWebView);
        AvisTracker::bind('MDI_WEBVIEW', $this->mdiWebView);

        $clip = 0x04000000; // WS_CLIPSIBLINGS

        // Row 1 (Y = 4): Tab Bar Buttons + New Tab (+) + Close Tab (x) + New Window
        for ($i = 0; $i < self::MAX_TABS; $i++) {
            $hTab = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_TAB_BASE + $i, 'Tab ' . ($i + 1), 4 + ($i * 92), 4, 90, 22, $clip);
            $this->tabButtons[$i] = $hTab;
        }
        $this->hwndBtnNewTab   = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_NEW_TAB, '+ Tab', 744, 4, 46, 22, $clip);
        $this->hwndBtnCloseTab = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_CLOSE_TAB, 'x', 792, 4, 24, 22, $clip);
        $this->hwndBtnNewWin   = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_NEW_WINDOW, 'New Win', 820, 4, 68, 22, $clip);

        // Row 2 (Y = 30): Back, Forward, Reload, Home, Set Home, Address Dropdown ComboBox, Go, + Bookmark
        $this->hwndBtnBack    = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_WV2_BACK, '<', 4, 30, 26, 24, $clip);
        $this->hwndBtnForward = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_WV2_FORWARD, '>', 32, 30, 26, 24, $clip);
        $this->hwndBtnReload  = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_WV2_RELOAD, 'Reload', 62, 30, 52, 24, $clip);
        $this->hwndBtnHome    = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_WV2_HOME, 'Home', 118, 30, 48, 24, $clip);
        $this->hwndBtnSetHome = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_WV2_SET_HOME, 'SetHome', 170, 30, 62, 24, $clip);

        // CBS_DROPDOWN (0x0002) | CBS_AUTOHSCROLL (0x0040) | WS_VSCROLL (0x00200000) | WS_CLIPSIBLINGS
        $comboStyle = 0x0002 | 0x0040 | 0x00200000 | $clip;
        $this->hwndComboUrl = AvisWinCtrl::createControl($this->mdiWebView, 'COMBOBOX', self::COMBO_WV2_URL, '', 236, 30, 420, 220, $comboStyle);
        $this->hwndBtnGo    = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_WV2_GO, 'Go', 660, 30, 38, 24, $clip);
        $this->hwndBtnAddBm = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_ADD_BOOKMARK, '+ Bookmark', 702, 30, 78, 24, $clip);

        // Row 3 (Y = 58): Bookmarks Strip
        for ($i = 0; $i < self::MAX_BM_BUTTONS; $i++) {
            $hBm = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_BM_BASE + $i, '', 4 + ($i * 86), 58, 84, 22, $clip);
            $this->bmButtons[$i] = $hBm;
        }
        $this->hwndBtnBmMenu = AvisWinCtrl::createControl($this->mdiWebView, 'BUTTON', self::BTN_BM_MENU, 'Bookmarks...', 700, 58, 82, 22, $clip);

        $rc = CvbIdeMdiChildren::getChildClientSize($this->mdiWebView);
        $w  = max(260, $rc['cw'] - 8);
        $h  = max(180, $rc['ch'] - 88);

        AvisWv2::initHeadless($this->buildsDir . '\\wv2_profile');
        $this->hWv2View = AvisWv2::attachHead($this->mdiWebView, 4, 84, $w, $h);

        $this->tabs      = array();
        $this->activeTab = 0;
        $this->syncUrlDropdown();
        $this->syncBookmarksBar();

        if ($this->hWv2View !== 0) {
            AvisWv2::showHead($this->hWv2View, true);
            $this->newTab($this->profile->getHomeUrl(), true);
        }

        $this->resize(true);
    }

    public function resize(bool $force = false): void
    {
        if ($this->mdiWebView === 0 || (int) AvisWin32::IsWindow($this->mdiWebView) === 0) {
            return;
        }
        if (CvbIdeMdiChildren::isMinimized($this->mdiWebView)) {
            return;
        }

        $rc = CvbIdeMdiChildren::getChildClientSize($this->mdiWebView);
        $cw = $rc['cw'];
        $ch = $rc['ch'];

        if ($cw < 240 || $ch < 140) {
            return;
        }
        if (!$force && $cw === $this->lastCw && $ch === $this->lastCh) {
            return;
        }

        $this->lastCw = $cw;
        $this->lastCh = $ch;

        $pad = 4;
        $gap = 4;

        // Row 1: Tab strip (Y = 4, H = 22)
        $tabCount    = max(1, count($this->tabs));
        $actionW     = 48 + $gap + 24 + $gap + 68; // +Tab, x, New Win
        $tabsAvailW  = max(120, $cw - ($pad * 2) - $actionW - $gap);
        $singleTabW  = max(64, min(140, (int) floor(($tabsAvailW - ($gap * ($tabCount - 1))) / $tabCount)));

        $curX = $pad;
        for ($i = 0; $i < self::MAX_TABS; $i++) {
            $hTab = $this->tabButtons[$i] ?? 0;
            if ($hTab === 0) {
                continue;
            }
            if ($i < $tabCount) {
                AvisWinCtrl::show($hTab, 5);
                AvisWinCtrl::setBounds($hTab, $curX, 4, $singleTabW, 22);
                $curX += $singleTabW + $gap;
            } else {
                AvisWinCtrl::show($hTab, 0);
            }
        }

        if ($this->hwndBtnNewTab !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnNewTab, $curX, 4, 48, 22);
            $curX += 48 + $gap;
        }
        if ($this->hwndBtnCloseTab !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnCloseTab, $curX, 4, 24, 22);
            $curX += 24 + $gap;
        }
        if ($this->hwndBtnNewWin !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnNewWin, $cw - $pad - 68, 4, 68, 22);
        }

        // Row 2: Navigation & Address Dropdown Bar (Y = 30, H = 24)
        $xBack    = $pad;
        $xFwd     = $xBack + 26 + 2;
        $xRel     = $xFwd + 26 + $gap;
        $xHome    = $xRel + 52 + $gap;
        $xSetHome = $xHome + 48 + $gap;
        $xCombo   = $xSetHome + 62 + $gap;

        $xAddBm   = $cw - $pad - 78;
        $xGo      = $xAddBm - $gap - 38;
        $wCombo   = max(80, $xGo - $xCombo - $gap);

        if ($this->hwndBtnBack !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnBack, $xBack, 30, 26, 24);
        }
        if ($this->hwndBtnForward !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnForward, $xFwd, 30, 26, 24);
        }
        if ($this->hwndBtnReload !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnReload, $xRel, 30, 52, 24);
        }
        if ($this->hwndBtnHome !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnHome, $xHome, 30, 48, 24);
        }
        if ($this->hwndBtnSetHome !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnSetHome, $xSetHome, 30, 62, 24);
        }
        if ($this->hwndComboUrl !== 0) {
            AvisWinCtrl::setBounds($this->hwndComboUrl, $xCombo, 30, $wCombo, 220);
        }
        if ($this->hwndBtnGo !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnGo, $xGo, 30, 38, 24);
        }
        if ($this->hwndBtnAddBm !== 0) {
            AvisWinCtrl::setBounds($this->hwndBtnAddBm, $xAddBm, 30, 78, 24);
        }

        // Row 3: Bookmarks Bar (Y = 58, H = 22)
        $bookmarks = $this->profile->getBookmarks();
        $bmAvailW  = max(100, $cw - ($pad * 2) - 86 - $gap);
        $bmX       = $pad;
for ($i = 0; $i < self::MAX_BM_BUTTONS; $i++) {
$hBm = $this->bmButtons[$i] ?? 0;
if ($hBm === 0) {
continue;
}
if (isset($bookmarks[$i]) && ($bmX + 86) <= ($pad + $bmAvailW)) {
AvisWinCtrl::show($hBm, 5);
AvisWinCtrl::setBounds($hBm, $bmX, 58, 86, 22);
$bmX += 86 + $gap;
} else {
AvisWinCtrl::show($hBm, 0);
}
}
if ($this->hwndBtnBmMenu !== 0) {
AvisWinCtrl::setBounds($this->hwndBtnBmMenu, $cw - $pad - 86, 58, 86, 22);
}
// Row 4: WebView2 Browser Canvas (Y = 84)
$viewY = 84;
if ($this->hWv2View !== 0 && method_exists(AvisWv2::class, 'resizeHead')) {
$viewW = max(160, $cw - ($pad * 2));
$viewH = max(100, $ch - $viewY - $pad);
AvisWv2::resizeHead($this->hWv2View, $pad, $viewY, $viewW, $viewH);
}
AvisWin32::InvalidateRect($this->mdiWebView, 0, true);
}
public function handleCommand(int $ctrlId, int $notify = 0): bool
{
if ($this->mdiWebView === 0) {
return false;
}
// Tab click (5110..5117)
if ($ctrlId >= self::BTN_TAB_BASE && $ctrlId < (self::BTN_TAB_BASE + self::MAX_TABS)) {
$tabIdx = $ctrlId - self::BTN_TAB_BASE;
$this->switchTab($tabIdx);
return true;
}
// Quick Bookmark button click (5150..5157)
if ($ctrlId >= self::BTN_BM_BASE && $ctrlId < (self::BTN_BM_BASE + self::MAX_BM_BUTTONS)) {
$bmIdx     = $ctrlId - self::BTN_BM_BASE;
$bookmarks = $this->profile->getBookmarks();
if (isset($bookmarks[$bmIdx])) {
$this->navigate($bookmarks[$bmIdx]['url']);
}
return true;
}
switch ($ctrlId) {
case self::BTN_NEW_TAB:
$this->newTab($this->profile->getHomeUrl(), false);
return true;
case self::BTN_CLOSE_TAB:
$this->closeTab($this->activeTab);
return true;
case self::BTN_NEW_WINDOW:
$curUrl = $this->tabs[$this->activeTab]['url'] ?? $this->profile->getHomeUrl();
$this->openNewBrowserWindow($curUrl);
return true;
case self::BTN_WV2_BACK:
$this->goBack();
return true;
case self::BTN_WV2_FORWARD:
$this->goForward();
return true;
case self::BTN_WV2_RELOAD:
$this->reload();
return true;
case self::BTN_WV2_HOME:
$this->navigate($this->profile->getHomeUrl());
return true;
case self::BTN_WV2_SET_HOME:
$url = $this->normalizeUrl(AvisWinCtrl::getText($this->hwndComboUrl, 2048));
if ($url !== '') {
$this->profile->setHomeUrl($url);
AvisBox::show('Browser Settings (Registry)', "Home page saved to Registry:\r\n{$url}");
}
return true;
case self::COMBO_WV2_URL:
// CBN_SELCHANGE (1) or CBN_SELENDOK (9): navigate immediately when user picks a saved URL from dropdown
if ($notify === 1 || $notify === 9) {
$idx     = AvisWinCtrl::getSelIndex($this->hwndComboUrl);
$history = $this->profile->getHistory();
if (isset($history[$idx])) {
$this->navigate($history[$idx]);
}
}
return true;
case self::BTN_WV2_GO:
$raw = AvisWinCtrl::getText($this->hwndComboUrl, 2048);
$url = $this->normalizeUrl($raw);
if ($url !== '') {
$this->navigate($url);
}
return true;
case self::BTN_ADD_BOOKMARK:
$url = $this->normalizeUrl(AvisWinCtrl::getText($this->hwndComboUrl, 2048));
if ($url !== '') {
$defaultTitle = $this->makeShortTitle($url);
$title        = AvisDialog::inputBox($this->mdiWebView, 'Add Bookmark', 'Bookmark title:', $defaultTitle);
if ($title !== null) {
$this->profile->addBookmark($title, $url);
$this->syncBookmarksBar();
$this->resize(true);
}
}
return true;
case self::BTN_BM_MENU:
$this->openBookmarksPopup();
return true;
}
return false;
}
public function newTab(string $url, bool $isWelcome = false): void
{
if (count($this->tabs) >= self::MAX_TABS) {
$this->switchTab(count($this->tabs) - 1);
$this->navigate($url);
return;
}
$cleanUrl = $isWelcome ? 'about:cvbphp-home' : $this->normalizeUrl($url);
if ($cleanUrl === '') {
$cleanUrl = $this->profile->getHomeUrl();
}
$this->tabs[] = array(
'title'   => $isWelcome ? 'Start Page' : $this->makeShortTitle($cleanUrl),
'url'     => $cleanUrl,
'isHome'  => $isWelcome,
'history' => array($cleanUrl),
'histPos' => 0,
);
$this->activeTab = count($this->tabs) - 1;
$this->syncTabsUi();
$this->resize(true);
if ($isWelcome) {
$this->renderWelcomePage();
} else {
$this->loadTabUrl($cleanUrl, false);
}
}
public function switchTab(int $index): void
{
if (!isset($this->tabs[$index])) {
return;
}
$this->activeTab = $index;
$tab             = $this->tabs[$index];
$this->syncTabsUi();
if ($tab['isHome'] || $tab['url'] === 'about:cvbphp-home') {
$this->renderWelcomePage();
} else {
$this->loadTabUrl($tab['url'], false);
}
}
public function closeTab(int $index): void
{
if (count($this->tabs) <= 1) {
// Reset last remaining tab to Start Page
$this->tabs[0] = array(
'title'   => 'Start Page',
'url'     => 'about:cvbphp-home',
'isHome'  => true,
'history' => array('about:cvbphp-home'),
'histPos' => 0,
);
$this->activeTab = 0;
$this->syncTabsUi();
$this->renderWelcomePage();
return;
}
array_splice($this->tabs, $index, 1);
if ($this->activeTab >= count($this->tabs)) {
$this->activeTab = count($this->tabs) - 1;
}
$this->resize(true);
$this->switchTab($this->activeTab);
}
public function navigate(string $url): void
{
$cleanUrl = $this->normalizeUrl($url);
if ($cleanUrl === '') {
return;
}
if (!isset($this->tabs[$this->activeTab])) {
$this->newTab($cleanUrl, false);
return;
}
$tab = &$this->tabs[$this->activeTab];
$tab['isHome'] = false;
$tab['url']    = $cleanUrl;
$tab['title']  = $this->makeShortTitle($cleanUrl);
// Trim forward stack & append to per-tab history
$tab['history']   = array_slice($tab['history'], 0, $tab['histPos'] + 1);
$tab['history'][] = $cleanUrl;
$tab['histPos']   = count($tab['history']) - 1;
unset($tab);
$this->profile->recordVisit($cleanUrl);
$this->syncUrlDropdown();
$this->syncTabsUi();
$this->loadTabUrl($cleanUrl, true);
}
public function goBack(): void
{
if (!isset($this->tabs[$this->activeTab])) {
return;
}
$tab = &$this->tabs[$this->activeTab];
if ($tab['histPos'] > 0) {
$tab['histPos']--;
$prevUrl       = $tab['history'][$tab['histPos']];
$tab['url']    = $prevUrl;
$tab['isHome'] = ($prevUrl === 'about:cvbphp-home');
$tab['title']  = $tab['isHome'] ? 'Start Page' : $this->makeShortTitle($prevUrl);
unset($tab);
$this->syncTabsUi();
if ($prevUrl === 'about:cvbphp-home') {
$this->renderWelcomePage();
} else {
$this->loadTabUrl($prevUrl, false);
}
return;
}
unset($tab);
if ($this->hWv2View !== 0 && method_exists(AvisWv2::class, 'goBack')) {
AvisWv2::goBack($this->hWv2View);
}
}
public function goForward(): void
{
if (!isset($this->tabs[$this->activeTab])) {
return;
}
$tab = &$this->tabs[$this->activeTab];
if ($tab['histPos'] < (count($tab['history']) - 1)) {
$tab['histPos']++;
$nextUrl       = $tab['history'][$tab['histPos']];
$tab['url']    = $nextUrl;
$tab['isHome'] = ($nextUrl === 'about:cvbphp-home');
$tab['title']  = $tab['isHome'] ? 'Start Page' : $this->makeShortTitle($nextUrl);
unset($tab);
$this->syncTabsUi();
if ($nextUrl === 'about:cvbphp-home') {
$this->renderWelcomePage();
} else {
$this->loadTabUrl($nextUrl, false);
}
return;
}
unset($tab);
if ($this->hWv2View !== 0 && method_exists(AvisWv2::class, 'goForward')) {
AvisWv2::goForward($this->hWv2View);
}
}
public function reload(): void
{
if (!isset($this->tabs[$this->activeTab])) {
return;
}
$tab = $this->tabs[$this->activeTab];
if ($tab['isHome'] || $tab['url'] === 'about:cvbphp-home') {
$this->renderWelcomePage();
} else {
$this->loadTabUrl($tab['url'], false);
}
}
public function openNewBrowserWindow(string $url): void
{
$target = ($url === '' || $url === 'about:cvbphp-home') ? $this->profile->getHomeUrl() : $this->normalizeUrl($url);
$offset = count($this->extraWindows) * 28;
$hwnd   = AvisWinCtrl::createWindow('CVBPHP WebView2 — ' . $target, 180 + $offset, 120 + $offset, 920, 620);
if ($hwnd === 0) {
return;
}
AvisWinCtrl::show($hwnd, 5);
$rc   = AvisRegState::getClientSize($hwnd);
$w    = max(320, (int) ($rc['cw'] ?? 900));
$h    = max(240, (int) ($rc['ch'] ?? 580));
$hWv2 = AvisWv2::attachHead($hwnd, 0, 0, $w, $h);
if ($hWv2 !== 0) {
AvisWv2::showHead($hWv2, true);
if (method_exists(AvisWv2::class, 'navigate')) {
AvisWv2::navigate($hWv2, $target);
} elseif (method_exists(AvisWv2::class, 'evalJs')) {
$esc = addslashes($target);
AvisWv2::evalJs($hWv2, "window.location.href = '{$esc}';");
}
}
$this->extraWindows[] = array('hwndWin' => $hwnd, 'hWv2' => $hWv2);
}
private function loadTabUrl(string $url, bool $updateAddressBox): void
{
if ($this->hWv2View === 0) {
return;
}
if ($updateAddressBox && $this->hwndComboUrl !== 0) {
AvisWinCtrl::setText($this->hwndComboUrl, $url);
}
if (method_exists(AvisWv2::class, 'navigate')) {
AvisWv2::navigate($this->hWv2View, $url);
} elseif (method_exists(AvisWv2::class, 'evalJs')) {
$escaped = addslashes($url);
AvisWv2::evalJs($this->hWv2View, "window.location.href = '{$escaped}';");
}
AvisWinCtrl::setText($this->mdiWebView, 'WebView2 Browser — ' . $url);
}
private function renderWelcomePage(): void
{
if ($this->hWv2View === 0) {
return;
}
if ($this->hwndComboUrl !== 0) {
AvisWinCtrl::setText($this->hwndComboUrl, $this->profile->getHomeUrl());
}
AvisWinCtrl::setText($this->mdiWebView, 'WebView2 Tabbed Browser — Start Page');
$homeEsc = htmlspecialchars($this->profile->getHomeUrl(), ENT_QUOTES, 'UTF-8');
$bmLinks = '';
foreach ($this->profile->getBookmarks() as $bm) {
$t = htmlspecialchars($bm['title'], ENT_QUOTES, 'UTF-8');
$u = htmlspecialchars($bm['url'], ENT_QUOTES, 'UTF-8');
$bmLinks .= "<a href="{$u}" style="display:inline-block;margin:4px 8px 4px 0;padding:8px 14px;background:#21262d;color:#58a6ff;border:1px solid #30363d;border-radius:6px;text-decoration:none;">{$t}";
}
$lt   = chr(60);
$html = $lt . '!doctype html>' . $lt . 'html>' . $lt . 'body style="background:#0d1117;color:#e6edf3;font-family:Segoe UI,sans-serif;padding:24px;">'
. $lt . 'h2 style="color:#58a6ff;margin-top:0;">CVBPHP v1.4 — Multi-Tab WebView2 Browser' . $lt . '/h2>'
. $lt . 'Home Page (Registry): ' . $homeEsc . ''
. $lt . 'Saved Bookmarks' . $bmLinks . ''
. $lt . ''
. $lt . 'Send WebMessage to PHP'
. $lt . '/body>' . $lt . '/html>';
AvisWv2::setHtml($this->hWv2View, $html, true);
}
private function syncTabsUi(): void
{
foreach ($this->tabs as $idx => $tab) {
$hBtn = $this->tabButtons[$idx] ?? 0;
if ($hBtn === 0) {
continue;
}
$prefix = ($idx === $this->activeTab) ? '* ' : '';
AvisWinCtrl::setText($hBtn, $prefix . $tab['title']);
}
$cur = $this->tabs[$this->activeTab] ?? null;
if ($cur !== null && $this->hwndComboUrl !== 0) {
$displayUrl = ($cur['url'] === 'about:cvbphp-home') ? $this->profile->getHomeUrl() : $cur['url'];
AvisWinCtrl::setText($this->hwndComboUrl, $displayUrl);
}
}
private function syncUrlDropdown(): void
{
if ($this->hwndComboUrl === 0) {
return;
}
$currentText = AvisWinCtrl::getText($this->hwndComboUrl, 2048);
AvisWinCtrl::clearItems($this->hwndComboUrl);
foreach ($this->profile->getHistory() as $item) {
AvisWinCtrl::addItem($this->hwndComboUrl, $item);
}
if ($currentText !== '') {
AvisWinCtrl::setText($this->hwndComboUrl, $currentText);
}
}
private function syncBookmarksBar(): void
{
$bookmarks = $this->profile->getBookmarks();
for ($i = 0; $i < self::MAX_BM_BUTTONS; $i++) {
$hBm = $this->bmButtons[$i] ?? 0;
if ($hBm === 0) {
continue;
}
if (isset($bookmarks[$i])) {
AvisWinCtrl::setText($hBm, $bookmarks[$i]['title']);
}
}
}
private function openBookmarksPopup(): void
{
$hPopup = (int) AvisWin32::CreatePopupMenu();
if ($hPopup === 0) {
return;
}
$bookmarks = $this->profile->getBookmarks();
$MF_STRING = 0x0000;
$MF_SEP    = 0x0800;
AvisWin32::AppendMenuA($hPopup, $MF_STRING, 1, 'Bookmark Current Page...');
AvisWin32::AppendMenuA($hPopup, $MF_STRING, 2, 'Remove Current Page From Bookmarks');
AvisWin32::AppendMenuA($hPopup, $MF_SEP, 0, '');
foreach ($bookmarks as $idx => $bm) {
AvisWin32::AppendMenuA($hPopup, $MF_STRING, 100 + $idx, $bm['title'] . '  (' . $bm['url'] . ')');
}
$wr     = AvisRegState::getWindowRect($this->hwndBtnBmMenu);
$x      = (int) ($wr['x'] ?? 0);
$y      = (int) ($wr['y'] ?? 0) + 22;
$picked = (int) AvisWin32::TrackPopupMenu($hPopup, 0x0100, $x, $y, 0, $this->mdiWebView, 0);
AvisWin32::DestroyMenu($hPopup);
if ($picked === 1) {
$this->handleCommand(self::BTN_ADD_BOOKMARK, 0);
} elseif ($picked === 2) {
$url = $this->normalizeUrl(AvisWinCtrl::getText($this->hwndComboUrl, 2048));
if ($url !== '') {
$this->profile->removeBookmark($url);
$this->syncBookmarksBar();
$this->resize(true);
}
} elseif ($picked >= 100 && isset($bookmarks[$picked - 100])) {
$this->navigate($bookmarks[$picked - 100]['url']);
}
}
private function normalizeUrl(string $raw): string
{
$url = trim($raw);
if ($url === '' || $url === 'about:cvbphp-home') {
return '';
}
if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
$url = 'https://' . $url;
}
return $url;
}
private function makeShortTitle(string $url): string
{
$host = parse_url($url, PHP_URL_HOST);
if (is_string($host) && $host !== '') {
$short = preg_replace('/^www./i', '', $host) ?: $host;
return mb_substr($short, 0, 16);
}
return mb_substr($url, 0, 16);
}
}