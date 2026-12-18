<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbBrowserProfile.php';
require_once __DIR__ . '\\CvbIdeWebViewRenderer.php';
require_once __DIR__ . '\\CvbIdeWebViewTabs.php';
require_once __DIR__ . '\\CvbIdeWebViewBookmarks.php';
require_once __DIR__ . '\\CvbIdeWebViewLayout.php';

/**
 * CVBPHP v1.4 — Multi-Tab WebView2 Browser MDI Child Coordinator
 * Location: programs\ide\CvbIdeWebViewChild.php
 */
final class CvbIdeWebViewChild
{
    // Tab Bar Controls
    public const CTRL_NATIVE_TAB   = CvbIdeWebViewTabs::CTRL_NATIVE_TAB;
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
    public array $bmButtons = array();

    private string $buildsDir;
    private CvbBrowserProfile $profile;
    private CvbIdeWebViewRenderer $renderer;
    private CvbIdeWebViewTabs $tabs;
    private CvbIdeWebViewBookmarks $bookmarks;
    private CvbIdeWebViewLayout $layout;

    public function __construct(string $buildsDir)
    {
        $this->buildsDir = $buildsDir;
        $this->profile   = new CvbBrowserProfile($buildsDir);
        $this->renderer  = new CvbIdeWebViewRenderer($this->profile);
        $this->tabs      = new CvbIdeWebViewTabs($this->profile, $this->renderer);
        $this->bookmarks = new CvbIdeWebViewBookmarks($this->profile, $this->renderer);
        $this->layout    = new CvbIdeWebViewLayout();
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

        $this->layout->resetCache();
        $this->layout->buildControls($this, $this->tabs, $this->mdiWebView);

        $rc = CvbIdeMdiChildren::getChildClientSize($this->mdiWebView);
        $w  = max(260, $rc['cw'] - 8);
        $h  = max(180, $rc['ch'] - 90);

        AvisWv2::initHeadless($this->buildsDir . '\\wv2_profile');
        $this->hWv2View = AvisWv2::attachHead($this->mdiWebView, 4, 86, $w, $h);

        $this->tabs->reset();
        $this->bookmarks->syncUrlDropdown($this->hwndComboUrl);
        $this->bookmarks->syncBookmarksBar($this->bmButtons);

        if ($this->hWv2View !== 0) {
            for ($p = 0; $p < 12; $p++) {
                AvisWv2::pumpEvents(16);
                AvisWin32::Sleep(10);
            }
            AvisWv2::showHead($this->hWv2View, true);
            $this->newTab($this->profile->getHomeUrl(), true);
            AvisWv2::pumpEvents(16);
        }

        $this->resize(true);
    }

    public function resize(bool $force = false): void
    {
        $this->layout->resize($this, $this->tabs, $this->profile, $force);
        if ($this->mdiWebView !== 0) {
            $this->tabs->handleTabNotify($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl);
        }
    }


    public function handleCommand(int $ctrlId, int $notify = 0): bool
    {
        if ($this->mdiWebView === 0) {
            return false;
        }

        if ($ctrlId === self::CTRL_NATIVE_TAB) {
            return $this->tabs->handleTabNotify($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl);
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
                $this->closeTab($this->tabs->getActiveIndex());
                return true;

            case self::BTN_NEW_WINDOW:
                $this->openNewBrowserWindow($this->tabs->getActiveUrl());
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
                $url = $this->renderer->normalizeUrl(AvisWinCtrl::getText($this->hwndComboUrl, 2048));
                if ($url !== '') {
                    $this->profile->setHomeUrl($url);
                    AvisBox::show('Browser Settings (Registry)', "Home page saved to Registry:\r\n{$url}");
                }
                return true;

            case self::COMBO_WV2_URL:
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
                $url = $this->renderer->normalizeUrl($raw);
                if ($url !== '') {
                    $this->navigate($url);
                }
                return true;

            case self::BTN_ADD_BOOKMARK:
                if ($this->bookmarks->promptAddBookmark($this->mdiWebView, $this->hwndComboUrl, $this->bmButtons)) {
                    $this->resize(true);
                }
                return true;

            case self::BTN_BM_MENU:
                $pickedUrl = $this->bookmarks->openBookmarksPopup(
                    $this->mdiWebView,
                    $this->hwndBtnBmMenu,
                    $this->hwndComboUrl,
                    $this->bmButtons,
                    function (): void {
                        $this->resize(true);
                    }
                );
                if ($pickedUrl !== null) {
                    $this->navigate($pickedUrl);
                }
                return true;
        }

        return false;
    }

    public function newTab(string $url, bool $isWelcome = false): void
    {
        $this->tabs->newTab($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl, $url, $isWelcome);
        $this->resize(true);
    }

    public function switchTab(int $index): void
    {
        $this->tabs->switchTab($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl, $index);
    }

    public function closeTab(int $index): void
    {
        $this->tabs->closeTab($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl, $index);
        $this->resize(true);
    }

    public function navigate(string $url): void
    {
        if ($this->tabs->navigate($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl, $url)) {
            $this->bookmarks->syncUrlDropdown($this->hwndComboUrl);
        }
    }

    public function goBack(): void
    {
        $this->tabs->goBack($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl);
    }

    public function goForward(): void
    {
        $this->tabs->goForward($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl);
    }

    public function reload(): void
    {
        $this->tabs->reload($this->mdiWebView, $this->hWv2View, $this->hwndComboUrl);
    }

    public function openNewBrowserWindow(string $url): void
    {
        $this->renderer->openNewBrowserWindow($url);
    }
}
