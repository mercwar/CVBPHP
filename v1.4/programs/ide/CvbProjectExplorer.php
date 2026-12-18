<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — VB6 Project Explorer Tree with Add/Remove File Management
 * Location: programs\ide\CvbProjectExplorer.php
 */
final class CvbProjectExplorer
{
    private string $rootDir;
    private int $hwndTree = 0;

    /** @var array<int, string> */
    private array $nodePathMap = [];

    public function __construct(string $rootDir)
    {
        $this->rootDir = rtrim($rootDir, "\\/");
    }

    public function attachTree(int $hwndTree): void
    {
        $this->hwndTree = $hwndTree;
        AvisTracker::bind('IDE_PROJECT_TREE', $hwndTree);
        $this->refresh();
    }

    public function refresh(): void
    {
        if ($this->hwndTree === 0) {
            return;
        }

        AvisTree::clear($this->hwndTree);
        $this->nodePathMap = [];

        $sections = [
            'Forms & Builds (programs\\builds)' => $this->rootDir . '\\programs\\builds',
            'Class Mods (programs\\mods)'       => $this->rootDir . '\\programs\\mods',
            'IDE Core (programs\\ide)'          => $this->rootDir . '\\programs\\ide',
            'Examples (programs\\examples)'     => $this->rootDir . '\\programs\\examples',
            'Headers (ext\\redist\\header)'     => $this->rootDir . '\\ext\\redist\\header',
            'Exports (ext\\redist\\def)'        => $this->rootDir . '\\ext\\redist\\def',
        ];

        $idx = 0;
        foreach ($sections as $title => $dir) {
            if (!AvisFio::dirExists($dir)) {
                continue;
            }
            $rootNode = AvisTree::addRoot($this->hwndTree, $title, $dir);
            $this->nodePathMap[$idx++] = $dir;

            $files = AvisRoot::listFolder($dir, '*');
            sort($files, SORT_NATURAL | SORT_FLAG_CASE);
            foreach ($files as $file) {
                $full = AvisRoot::makePath($dir, $file);
                if (AvisFio::exists($full)) {
                    AvisTree::addChild($this->hwndTree, $rootNode, $file, $full);
                    $this->nodePathMap[$idx++] = $full;
                }
            }
        }
    }

    public function getSelectedFile(): string
    {
        if ($this->hwndTree === 0) {
            return '';
        }

        $tag = AvisTree::getSelectedTag($this->hwndTree);
        if ($tag !== '' && AvisFio::exists($tag)) {
            return $tag;
        }

        $selIdx = AvisWinCtrl::getSelIndex($this->hwndTree);
        if ($selIdx >= 0 && isset($this->nodePathMap[$selIdx]) && AvisFio::exists($this->nodePathMap[$selIdx])) {
            return $this->nodePathMap[$selIdx];
        }

        return '';
    }

    public function addNewFile(string $fileName): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_.\-]/', '', trim($fileName)) ?: '';
        if ($clean === '') {
            return '';
        }
        if (!str_contains($clean, '.')) {
            $clean .= '.avis';
        }

        $buildsDir = $this->rootDir . '\\programs\\builds';
        AvisRoot::ensureDir($buildsDir);
        $targetPath = AvisRoot::makePath($buildsDir, $clean);

        if (!AvisFio::exists($targetPath)) {
            $stub = "<?php\r\ndeclare(strict_types=1);\r\n\r\nrequire_once dirname(__DIR__, 2) . '\\programs\\mods\\AvisMods.php';\r\n\r\n// New CVBPHP module: {$clean}\r\n";
            AvisFio::writeText($targetPath, $stub);
        }

        $this->refresh();
        return $targetPath;
    }

    public function removeSelectedBuildFile(): string
    {
        $selected = $this->getSelectedFile();
        if ($selected === '') {
            return '';
        }

        $buildsDir = strtolower($this->rootDir . '\\programs\\builds\\');
        if (!str_starts_with(strtolower($selected), $buildsDir)) {
            AvisBox::show('Protected File', "Only user files inside programs\\builds\\ can be removed from the Project Explorer:\r\n" . $selected);
            return '';
        }

        if (AvisFio::delete($selected)) {
            $this->refresh();
            return $selected;
        }

        return '';
    }
}
