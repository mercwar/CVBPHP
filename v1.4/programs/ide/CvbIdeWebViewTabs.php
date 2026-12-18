<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Native AvisTab Multi-Tab State & Per-Tab Navigation History
 * Location: programs\ide\CvbIdeWebViewTabs.php
 */
final class CvbIdeWebViewTabs
{
    public const CTRL_NATIVE_TAB = 5109;

    public int $hNativeTab = 0;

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

    private CvbBrowserProfile $profile;
    private CvbIdeWebViewRenderer $renderer;

    public function __construct(CvbBrowserProfile $profile, CvbIdeWebViewRenderer $renderer)
    {
        $this->profile  = $profile;
        $this->renderer = $renderer;
    }

    public function initControl(int $mdiWebView, int $x, int $y, int $width, int $height): int
    {
        if ($this->hNativeTab !== 0) {
            AvisTab::destroy($this->hNativeTab);
            $this->hNativeTab = 0;
        }
        $this->hNativeTab = AvisTab::createW($mdiWebView, self::CTRL_NATIVE_TAB, $x, $y, $width, $height);
        return $this->hNativeTab;
    }

    public function resizeControl(int $x, int $y, int $width, int $height): void
    {
        if ($this->hNativeTab !== 0) {
            AvisTab::resize($this->hNativeTab, $x, $y, $width, $height);
        }
    }

    public function reset(): void
    {
        if ($this->hNativeTab !== 0) {
            $existing = AvisTab::getCount($this->hNativeTab);
            for ($i = $existing - 1; $i >= 0; $i--) {
                AvisTab::removeTab($this->hNativeTab, $i, false);
            }
        }
        $this->tabs      = array();
        $this->activeTab = 0;
    }

    public function getCount(): int
    {
        return count($this->tabs);
    }

    public function getActiveIndex(): int
    {
        if ($this->hNativeTab !== 0) {
            $sel = AvisTab::getSelected($this->hNativeTab);
            if ($sel >= 0 && isset($this->tabs[$sel])) {
                $this->activeTab = $sel;
            }
        }
        return $this->activeTab;
    }

    public function getActiveUrl(): string
    {
        $idx = $this->getActiveIndex();
        return $this->tabs[$idx]['url'] ?? $this->profile->getHomeUrl();
    }

    public function newTab(int $mdiWebView, int $hWv2View, int $hwndComboUrl, string $url, bool $isWelcome = false): void
    {
        $cleanUrl = $isWelcome ? 'about:cvbphp-home' : $this->renderer->normalizeUrl($url);
        if ($cleanUrl === '') {
            $cleanUrl = $this->profile->getHomeUrl();
        }

        $title = $isWelcome ? 'Start Page' : $this->renderer->makeShortTitle($cleanUrl);

        $this->tabs[] = array(
            'title'   => $title,
            'url'     => $cleanUrl,
            'isHome'  => $isWelcome,
            'history' => array($cleanUrl),
            'histPos' => 0,
        );
        $this->activeTab = count($this->tabs) - 1;

        if ($this->hNativeTab !== 0) {
            $newIdx = AvisTab::addTabW($this->hNativeTab, $title, $cleanUrl, $hWv2View);
            if ($newIdx >= 0) {
                AvisTab::select($this->hNativeTab, $newIdx);
            }
        }

        $this->syncAddressBox($hwndComboUrl);

        if ($isWelcome) {
            $this->renderer->renderWelcomePage($mdiWebView, $hWv2View, $hwndComboUrl);
        } else {
            $this->renderer->loadUrl($mdiWebView, $hWv2View, $hwndComboUrl, $cleanUrl, false);
        }
    }

    public function switchTab(int $mdiWebView, int $hWv2View, int $hwndComboUrl, int $index): void
    {
        if (!isset($this->tabs[$index])) {
            return;
        }
        $this->activeTab = $index;

        if ($this->hNativeTab !== 0 && AvisTab::getSelected($this->hNativeTab) !== $index) {
            AvisTab::select($this->hNativeTab, $index);
        }

        $tab = $this->tabs[$index];
        $this->syncAddressBox($hwndComboUrl);

        if ($tab['isHome'] || $tab['url'] === 'about:cvbphp-home') {
            $this->renderer->renderWelcomePage($mdiWebView, $hWv2View, $hwndComboUrl);
        } else {
            $this->renderer->loadUrl($mdiWebView, $hWv2View, $hwndComboUrl, $tab['url'], false);
        }
    }

    public function closeTab(int $mdiWebView, int $hWv2View, int $hwndComboUrl, int $index): void
    {
        if (count($this->tabs) <= 1) {
            $this->tabs[0] = array(
                'title'   => 'Start Page',
                'url'     => 'about:cvbphp-home',
                'isHome'  => true,
                'history' => array('about:cvbphp-home'),
                'histPos' => 0,
            );
            $this->activeTab = 0;

            if ($this->hNativeTab !== 0) {
                AvisTab::setTitleW($this->hNativeTab, 0, 'Start Page');
                AvisTab::setFilePathW($this->hNativeTab, 0, 'about:cvbphp-home');
                AvisTab::select($this->hNativeTab, 0);
            }

            $this->syncAddressBox($hwndComboUrl);
            $this->renderer->renderWelcomePage($mdiWebView, $hWv2View, $hwndComboUrl);
            return;
        }

        array_splice($this->tabs, $index, 1);
        if ($this->hNativeTab !== 0) {
            AvisTab::removeTab($this->hNativeTab, $index, false);
        }

        if ($this->activeTab >= count($this->tabs)) {
            $this->activeTab = count($this->tabs) - 1;
        }
        $this->switchTab($mdiWebView, $hWv2View, $hwndComboUrl, $this->activeTab);
    }

    public function navigate(int $mdiWebView, int $hWv2View, int $hwndComboUrl, string $url): bool
    {
        $cleanUrl = $this->renderer->normalizeUrl($url);
        if ($cleanUrl === '') {
            return false;
        }

        if (!isset($this->tabs[$this->activeTab])) {
            $this->newTab($mdiWebView, $hWv2View, $hwndComboUrl, $cleanUrl, false);
            return true;
        }

        $shortTitle = $this->renderer->makeShortTitle($cleanUrl);

        $tab = &$this->tabs[$this->activeTab];
        $tab['isHome'] = false;
        $tab['url']    = $cleanUrl;
        $tab['title']  = $shortTitle;

        $tab['history']   = array_slice($tab['history'], 0, $tab['histPos'] + 1);
        $tab['history'][] = $cleanUrl;
        $tab['histPos']   = count($tab['history']) - 1;
        unset($tab);

        if ($this->hNativeTab !== 0) {
            AvisTab::setTitleW($this->hNativeTab, $this->activeTab, $shortTitle);
            AvisTab::setFilePathW($this->hNativeTab, $this->activeTab, $cleanUrl);
        }

        $this->profile->recordVisit($cleanUrl);
        $this->syncAddressBox($hwndComboUrl);
        $this->renderer->loadUrl($mdiWebView, $hWv2View, $hwndComboUrl, $cleanUrl, true);
        return true;
    }

    public function goBack(int $mdiWebView, int $hWv2View, int $hwndComboUrl): void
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
            $tab['title']  = $tab['isHome'] ? 'Start Page' : $this->renderer->makeShortTitle($prevUrl);
            $newTitle      = $tab['title'];
            unset($tab);

            if ($this->hNativeTab !== 0) {
                AvisTab::setTitleW($this->hNativeTab, $this->activeTab, $newTitle);
                AvisTab::setFilePathW($this->hNativeTab, $this->activeTab, $prevUrl);
            }

            $this->syncAddressBox($hwndComboUrl);
            if ($prevUrl === 'about:cvbphp-home') {
                $this->renderer->renderWelcomePage($mdiWebView, $hWv2View, $hwndComboUrl);
            } else {
                $this->renderer->loadUrl($mdiWebView, $hWv2View, $hwndComboUrl, $prevUrl, false);
            }
            return;
        }
        unset($tab);

        if ($hWv2View !== 0 && method_exists(AvisWv2::class, 'goBack')) {
            AvisWv2::goBack($hWv2View);
        }
    }

    public function goForward(int $mdiWebView, int $hWv2View, int $hwndComboUrl): void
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
            $tab['title']  = $tab['isHome'] ? 'Start Page' : $this->renderer->makeShortTitle($nextUrl);
            $newTitle      = $tab['title'];
            unset($tab);

            if ($this->hNativeTab !== 0) {
                AvisTab::setTitleW($this->hNativeTab, $this->activeTab, $newTitle);
                AvisTab::setFilePathW($this->hNativeTab, $this->activeTab, $nextUrl);
            }

            $this->syncAddressBox($hwndComboUrl);
            if ($nextUrl === 'about:cvbphp-home') {
                $this->renderer->renderWelcomePage($mdiWebView, $hWv2View, $hwndComboUrl);
            } else {
                $this->renderer->loadUrl($mdiWebView, $hWv2View, $hwndComboUrl, $nextUrl, false);
            }
            return;
        }
        unset($tab);

        if ($hWv2View !== 0 && method_exists(AvisWv2::class, 'goForward')) {
            AvisWv2::goForward($hWv2View);
        }
    }

    public function reload(int $mdiWebView, int $hWv2View, int $hwndComboUrl): void
    {
        if (!isset($this->tabs[$this->activeTab])) {
            return;
        }
        $tab = $this->tabs[$this->activeTab];
        if ($tab['isHome'] || $tab['url'] === 'about:cvbphp-home') {
            $this->renderer->renderWelcomePage($mdiWebView, $hWv2View, $hwndComboUrl);
        } else {
$this->renderer->loadUrl($mdiWebView, $hWv2View, $hwndComboUrl, $tab['url'], false);
}
}
public function handleTabNotify(int $mdiWebView, int $hWv2View, int $hwndComboUrl): bool
{
if ($this->hNativeTab === 0) {
return false;
}
$sel = AvisTab::getSelected($this->hNativeTab);
if ($sel >= 0 && $sel !== $this->activeTab && isset($this->tabs[$sel])) {
$this->switchTab($mdiWebView, $hWv2View, $hwndComboUrl, $sel);
return true;
}
return false;
}
private function syncAddressBox(int $hwndComboUrl): void
{
$cur = $this->tabs[$this->activeTab] ?? null;
if ($cur !== null && $hwndComboUrl !== 0) {
$displayUrl = ($cur['url'] === 'about:cvbphp-home') ? $this->profile->getHomeUrl() : $cur['url'];
AvisWinCtrl::setText($hwndComboUrl, $displayUrl);
}
}
}