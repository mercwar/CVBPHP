<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Browser Home URL, History & Bookmarks Persistence (Local JSON Profile)
 * Location: programs\ide\CvbBrowserProfile.php
 */
final class CvbBrowserProfile
{
    private const DEFAULT_HOME = 'https://google.com';
    private const MAX_HISTORY  = 25;

    private string $profileFile;

    public function __construct(string $buildsDir)
    {
        $dir = rtrim($buildsDir, "\\/") . DIRECTORY_SEPARATOR . 'wv2_profile';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $this->profileFile = $dir . DIRECTORY_SEPARATOR . 'browser_profile.json';
    }

    public function getHomeUrl(): string
    {
        $data = $this->readProfile();
        $home = trim((string) ($data['homeUrl'] ?? ''));
        return $home !== '' ? $home : self::DEFAULT_HOME;
    }

    public function setHomeUrl(string $url): void
    {
        $clean = trim($url);
        if ($clean === '') {
            return;
        }
        $data            = $this->readProfile();
        $data['homeUrl'] = $clean;
        $this->writeProfile($data);
    }

    /**
     * @return string[]
     */
    public function getHistory(): array
    {
        $data = $this->readProfile();
        $raw  = is_array($data['history'] ?? null) ? $data['history'] : array();
        $list = array();

        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $list[] = trim($item);
            }
        }

        $home = $this->getHomeUrl();
        if (!in_array($home, $list, true)) {
            array_unshift($list, $home);
        }
        return $list;
    }

    public function recordVisit(string $url): void
    {
        $clean = trim($url);
        if ($clean === '' || $clean === 'about:cvbphp-home') {
            return;
        }

        $list = array_values(array_filter(
            $this->getHistory(),
            static fn(string $item): bool => strcasecmp($item, $clean) !== 0
        ));
        array_unshift($list, $clean);
        $list = array_slice($list, 0, self::MAX_HISTORY);

        $data            = $this->readProfile();
        $data['history'] = $list;
        $this->writeProfile($data);
    }

    /**
     * @return array<int, array{title: string, url: string}>
     */
    public function getBookmarks(): array
    {
        $data = $this->readProfile();
        $raw  = is_array($data['bookmarks'] ?? null) ? $data['bookmarks'] : array();
        $out  = array();

        foreach ($raw as $entry) {
            if (is_array($entry) && isset($entry['title'], $entry['url'])) {
                $out[] = array(
                    'title' => (string) $entry['title'],
                    'url'   => (string) $entry['url'],
                );
            }
        }
        return $out;
    }

    public function addBookmark(string $title, string $url): void
    {
        $cleanUrl   = trim($url);
        $cleanTitle = trim($title);
        if ($cleanUrl === '') {
            return;
        }
        if ($cleanTitle === '') {
            $cleanTitle = $cleanUrl;
        }

        $bookmarks = $this->getBookmarks();
        $updated   = false;

        foreach ($bookmarks as &$bm) {
            if (strcasecmp($bm['url'], $cleanUrl) === 0) {
                $bm['title'] = $cleanTitle;
                $updated     = true;
                break;
            }
        }
        unset($bm);

        if (!$updated) {
            $bookmarks[] = array(
                'title' => $cleanTitle,
                'url'   => $cleanUrl,
            );
        }

        $data              = $this->readProfile();
        $data['bookmarks'] = $bookmarks;
        $this->writeProfile($data);
    }

    public function removeBookmark(string $url): void
    {
        $cleanUrl = trim($url);
        if ($cleanUrl === '') {
            return;
        }

        $filtered = array_values(array_filter(
            $this->getBookmarks(),
            static fn(array $bm): bool => strcasecmp($bm['url'], $cleanUrl) !== 0
        ));

        $data              = $this->readProfile();
        $data['bookmarks'] = $filtered;
        $this->writeProfile($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function readProfile(): array
    {
        if (!is_file($this->profileFile)) {
            return array();
        }
        $raw = @file_get_contents($this->profileFile);
        if (!is_string($raw) || $raw === '') {
            return array();
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : array();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeProfile(array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            @file_put_contents($this->profileFile, $json);
        }
    }
}
