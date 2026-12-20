<?php
declare(strict_types=1);

class CvbWebBrowserStorage
{
    public const CB_ADDSTRING  = 0x0143;
    public const CB_RESETCONTENT = 0x014B;

    public static function getStorageDir(): string
    {
        $base = getenv('LOCALAPPDATA');
        if (!is_string($base) || $base === '') {
            $base = getenv('APPDATA');
        }
        if (!is_string($base) || $base === '') {
            $home = getenv('USERPROFILE') ?: sys_get_temp_dir();
            $base = rtrim($home, '/\\') . DIRECTORY_SEPARATOR . 'AppData' . DIRECTORY_SEPARATOR . 'Local';
        }

        $dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'darkcom';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $dir;
    }

    /**
     * @return array<int, string>
     */
    public static function loadHistory(): array
    {
        $file = self::getStorageDir() . DIRECTORY_SEPARATOR . 'browser_history.json';
        if (!is_file($file)) {
            return array('https://google.com', 'https://github.com', 'https://php.net');
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? array_values(array_filter($data, 'is_string')) : array('https://google.com');
    }

    public static function recordHistory(string $url): void
    {
        $url = trim($url);
        if ($url === '' || $url === 'about:blank') {
            return;
        }
        $list = self::loadHistory();
        $list = array_values(array_filter($list, static fn(string $item): bool => strcasecmp($item, $url) !== 0));
        array_unshift($list, $url);
        $list = array_slice($list, 0, 30);

        $file = self::getStorageDir() . DIRECTORY_SEPARATOR . 'browser_history.json';
        @file_put_contents($file, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /**
     * @return array<int, array{title: string, url: string}>
     */
    public static function loadBookmarks(): array
    {
        $file = self::getStorageDir() . DIRECTORY_SEPARATOR . 'browser_bookmarks.json';
        if (!is_file($file)) {
            return array(
                array('title' => 'Google', 'url' => 'https://google.com'),
                array('title' => 'PHP Manual', 'url' => 'https://php.net'),
            );
        }
        $data = json_decode((string) @file_get_contents($file), true);
        return is_array($data) ? $data : array();
    }

    public static function addBookmark(string $title, string $url): void
    {
        $url = trim($url);
        if ($url === '') {
            return;
        }
        $cleanTitle = trim($title) !== '' ? trim($title) : $url;
        $bookmarks  = self::loadBookmarks();
        $bookmarks  = array_values(array_filter($bookmarks, static fn(array $b): bool => strcasecmp((string) ($b['url'] ?? ''), $url) !== 0));
        array_unshift($bookmarks, array('title' => $cleanTitle, 'url' => $url));

        $file = self::getStorageDir() . DIRECTORY_SEPARATOR . 'browser_bookmarks.json';
        @file_put_contents($file, json_encode($bookmarks, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    public static function populateHistoryCombo(object $bridge, int $hCombo, string $currentUrl = ''): void
    {
        if ($hCombo === 0) {
            return;
        }
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hCombo, self::CB_RESETCONTENT, 0, 0));
        foreach (self::loadHistory() as $url) {
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hCombo, self::CB_ADDSTRING, 0, $url));
        }
        if ($currentUrl !== '') {
            $bridge->callWin32('user32.dll', 'SetWindowTextA', array($hCombo, $currentUrl));
        }
    }

    public static function populateBookmarkCombo(object $bridge, int $hCombo): void
    {
        if ($hCombo === 0) {
            return;
        }
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hCombo, self::CB_RESETCONTENT, 0, 0));
        foreach (self::loadBookmarks() as $bm) {
            $label = ($bm['title'] ?? 'Bookmark') . '  |  ' . ($bm['url'] ?? '');
            $bridge->callWin32('user32.dll', 'SendMessageA', array($hCombo, self::CB_ADDSTRING, 0, $label));
        }
        $bridge->callWin32('user32.dll', 'SetWindowTextA', array($hCombo, 'Bookmarks...'));
    }
}
