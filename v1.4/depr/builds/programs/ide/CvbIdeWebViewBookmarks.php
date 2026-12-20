<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Address Dropdown History & Bookmarks Strip/Popup Manager
 * Location: programs\ide\CvbIdeWebViewBookmarks.php
 */
final class CvbIdeWebViewBookmarks
{
    private CvbBrowserProfile $profile;
    private CvbIdeWebViewRenderer $renderer;

    public function __construct(CvbBrowserProfile $profile, CvbIdeWebViewRenderer $renderer)
    {
        $this->profile  = $profile;
        $this->renderer = $renderer;
    }

    public function syncUrlDropdown(int $hwndComboUrl): void
    {
        if ($hwndComboUrl === 0) {
            return;
        }
        $currentText = AvisWinCtrl::getText($hwndComboUrl, 2048);
        AvisWinCtrl::clearItems($hwndComboUrl);
        foreach ($this->profile->getHistory() as $item) {
            AvisWinCtrl::addItem($hwndComboUrl, $item);
        }
        if ($currentText !== '') {
            AvisWinCtrl::setText($hwndComboUrl, $currentText);
        }
    }

    /**
     * @param array<int, int> $bmButtons
     */
    public function syncBookmarksBar(array $bmButtons): void
    {
        $bookmarks = $this->profile->getBookmarks();
        for ($i = 0; $i < CvbIdeWebViewChild::MAX_BM_BUTTONS; $i++) {
            $hBm = $bmButtons[$i] ?? 0;
            if ($hBm === 0) {
                continue;
            }
            if (isset($bookmarks[$i])) {
                AvisWinCtrl::setText($hBm, $bookmarks[$i]['title']);
            }
        }
    }

    /**
     * @param array<int, int> $bmButtons
     */
    public function promptAddBookmark(int $mdiWebView, int $hwndComboUrl, array $bmButtons): bool
    {
        $url = $this->renderer->normalizeUrl(AvisWinCtrl::getText($hwndComboUrl, 2048));
        if ($url === '') {
            return false;
        }

        $defaultTitle = $this->renderer->makeShortTitle($url);
        $title        = AvisDialog::inputBox($mdiWebView, 'Add Bookmark', 'Bookmark title:', $defaultTitle);
        if ($title === null) {
            return false;
        }

        $this->profile->addBookmark($title, $url);
        $this->syncBookmarksBar($bmButtons);
        return true;
    }

    /**
     * Returns a URL string if the user picked a bookmark to navigate to, or null otherwise.
     *
     * @param array<int, int> $bmButtons
     */
    public function openBookmarksPopup(
        int $mdiWebView,
        int $hwndBtnBmMenu,
        int $hwndComboUrl,
        array $bmButtons,
        callable $onLayoutChanged
    ): ?string {
        $hPopup = (int) AvisWin32::CreatePopupMenu();
        if ($hPopup === 0) {
            return null;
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

        $wr     = AvisRegState::getWindowRect($hwndBtnBmMenu);
        $x      = (int) ($wr['x'] ?? 0);
        $y      = (int) ($wr['y'] ?? 0) + 22;
        $picked = (int) AvisWin32::TrackPopupMenu($hPopup, 0x0100, $x, $y, 0, $mdiWebView, 0);
        AvisWin32::DestroyMenu($hPopup);

        if ($picked === 1) {
            if ($this->promptAddBookmark($mdiWebView, $hwndComboUrl, $bmButtons)) {
                $onLayoutChanged();
            }
            return null;
        }

        if ($picked === 2) {
            $url = $this->renderer->normalizeUrl(AvisWinCtrl::getText($hwndComboUrl, 2048));
            if ($url !== '') {
                $this->profile->removeBookmark($url);
                $this->syncBookmarksBar($bmButtons);
                $onLayoutChanged();
            }
            return null;
        }

        if ($picked >= 100 && isset($bookmarks[$picked - 100])) {
            return $bookmarks[$picked - 100]['url'];
        }

        return null;
    }
}
