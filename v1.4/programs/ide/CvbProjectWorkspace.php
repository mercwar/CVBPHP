<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Project Folder & File Lifecycle Manager
 * Location: programs\ide\CvbProjectWorkspace.php
 */
final class CvbProjectWorkspace
{
    private string $projectsRoot;
    private string $projectName = 'DefaultProject';
    private string $projectDir  = '';
    private string $activeFile  = '';

    public function __construct(string $rootDir)
    {
        $this->projectsRoot = rtrim($rootDir, "\\/") . DIRECTORY_SEPARATOR . 'projects';
        if (!is_dir($this->projectsRoot)) {
            @mkdir($this->projectsRoot, 0777, true);
        }
        $this->openOrCreateProject('DefaultProject');
    }

    public function getProjectName(): string
    {
        return $this->projectName;
    }

    public function getProjectDir(): string
    {
        return $this->projectDir;
    }

    public function getActiveFilePath(): string
    {
        return $this->activeFile;
    }

    public function getActiveFileName(): string
    {
        return $this->activeFile !== '' ? basename($this->activeFile) : 'Form1.cvbphp';
    }

    public function openOrCreateProject(string $name): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', trim($name));
        if ($safe === '' || $safe === null) {
            $safe = 'Project1';
        }

        $this->projectName = $safe;
        $this->projectDir  = $this->projectsRoot . DIRECTORY_SEPARATOR . $safe;

        if (!is_dir($this->projectDir)) {
            @mkdir($this->projectDir, 0777, true);
        }
        if (!is_dir($this->projectDir . DIRECTORY_SEPARATOR . 'forms')) {
            @mkdir($this->projectDir . DIRECTORY_SEPARATOR . 'forms', 0777, true);
        }
        if (!is_dir($this->projectDir . DIRECTORY_SEPARATOR . 'modules')) {
            @mkdir($this->projectDir . DIRECTORY_SEPARATOR . 'modules', 0777, true);
        }

        $manifest = $this->projectDir . DIRECTORY_SEPARATOR . 'project.json';
        if (!is_file($manifest)) {
            $meta = array(
                'name'      => $safe,
                'createdAt' => date('Y-m-d H:i:s'),
                'startup'   => 'Form1.cvbphp',
            );
            @file_put_contents($manifest, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $defaultForm = $this->projectDir . DIRECTORY_SEPARATOR . 'Form1.cvbphp';
        if (!is_file($defaultForm)) {
            @file_put_contents($defaultForm, $this->buildDefaultFormTemplate('Form1'));
        }

        $this->activeFile = $defaultForm;
        return $defaultForm;
    }

    /**
     * @return array<int, array{name: string, path: string, folder: string}>
     */
    public function listProjectFiles(): array
    {
        if ($this->projectDir === '' || !is_dir($this->projectDir)) {
            return array();
        }

        $files = array();
        $it    = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->projectDir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($it as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $ext = strtolower($fileInfo->getExtension());
            if (!in_array($ext, array('cvbphp', 'avis', 'php', 'json'), true)) {
                continue;
            }
            $full   = $fileInfo->getPathname();
            $relDir = trim(str_replace($this->projectDir, '', $fileInfo->getPath()), "\\/");
            $files[] = array(
                'name'   => $fileInfo->getFilename(),
                'path'   => $full,
                'folder' => $relDir !== '' ? $relDir : '(root)',
            );
        }

        usort($files, static fn(array $a, array $b): int => strcasecmp($a['path'], $b['path']));
        return $files;
    }

    public function createNewFile(string $fileName, string $subFolder = ''): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', trim($fileName));
        if ($clean === '' || $clean === null) {
            $clean = 'Form' . rand(2, 99) . '.cvbphp';
        }
        if (!str_contains($clean, '.')) {
            $clean .= '.cvbphp';
        }

        $targetDir = $this->projectDir;
        if ($subFolder !== '') {
            $targetDir .= DIRECTORY_SEPARATOR . trim($subFolder, "\\/");
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0777, true);
            }
        }

        $fullPath  = $targetDir . DIRECTORY_SEPARATOR . $clean;
        $className = preg_replace('/[^A-Za-z0-9_]/', '', pathinfo($clean, PATHINFO_FILENAME)) ?: 'FormModule';

        if (!is_file($fullPath)) {
            $tpl = str_ends_with(strtolower($clean), '.cvbphp')
                ? $this->buildDefaultFormTemplate($className)
                : "<?php\r\ndeclare(strict_types=1);\r\n\r\n// Module: {$clean}\r\n";
            @file_put_contents($fullPath, $tpl);
        }

        $this->activeFile = $fullPath;
        return $fullPath;
    }

    public function saveFile(string $filePath, string $content): bool
    {
        $target = trim($filePath) !== '' ? trim($filePath) : $this->activeFile;
        if ($target === '') {
            return false;
        }
        $dir = dirname($target);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $this->activeFile = $target;
        return @file_put_contents($target, $content) !== false;
    }

    public function deleteFile(string $filePath): bool
    {
        $target = trim($filePath);
        if ($target === '' || !is_file($target)) {
            return false;
        }
        // Prevent deleting project.json
        if (strcasecmp(basename($target), 'project.json') === 0) {
            return false;
        }
        $ok = @unlink($target);
        if ($ok && strcasecmp($this->activeFile, $target) === 0) {
            $remaining        = $this->listProjectFiles();
            $this->activeFile = $remaining[0]['path'] ?? '';
        }
        return $ok;
    }

    public function loadFile(string $filePath): string
    {
        if ($filePath === '' || !is_file($filePath)) {
            return '';
        }
        $this->activeFile = $filePath;
        return (string) @file_get_contents($filePath);
    }

    private function buildDefaultFormTemplate(string $formName): string
    {
        $openTag  = chr(60) . '?php';
        $closeTag = chr(63) . chr(62);
        return $openTag . "\r\ndeclare(strict_types=1);\r\n\r\n"
            . "// CVBPHP v1.4 Form: {$formName}\r\n"
            . "final class {$formName}\r\n{\r\n    public function onLoad(): void\r\n    {\r\n    }\r\n}\r\n"
            . $closeTag . "\r\n";
    }
}
