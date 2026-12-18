<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Left-Dock Project & Redist File Tree Controller
 * Location: programs\ide\CvbProjectTree.php
 */
final class CvbProjectTree
{
    private AvisDllMatrix $matrix;
    private AvisUiEngine $ui;

    /** @var array<int, string> */
    private array $flatPathMap = [];

    public function __construct(AvisDllMatrix $matrix, AvisUiEngine $ui)
    {
        $this->matrix = $matrix;
        $this->ui     = $ui;
    }

    public function populate(int $hTree): void
    {
        $this->ui->clearTree($hTree);
        $this->flatPathMap = [];

        $folders = [
            'programs\\builds'   => $this->matrix->rootDir . '\\programs\\builds',
            'programs\\core'     => $this->matrix->rootDir . '\\programs\\core',
            'programs\\ide'      => $this->matrix->rootDir . '\\programs\\ide',
            'programs\\examples' => $this->matrix->rootDir . '\\programs\\examples',
            'ext\\redist\\def'   => $this->matrix->defDir,
            'ext\\redist\\header'=> $this->matrix->headerDir,
        ];

        $rowIndex = 0;
        foreach ($folders as $label => $dirPath) {
            if (!is_dir($dirPath)) {
                continue;
            }
            $rootNode = $this->ui->addTreeRoot($hTree, $label);
            $this->flatPathMap[$rowIndex++] = $dirPath;

            $entries = scandir($dirPath) ?: [];
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $fullPath = $dirPath . DIRECTORY_SEPARATOR . $entry;
                if (is_file($fullPath)) {
                    $this->ui->addTreeChild($hTree, $rootNode, $entry, $fullPath);
                    $this->flatPathMap[$rowIndex++] = $fullPath;
                }
            }
        }
    }

    public function resolveSelectedPath(int $hTree): string
    {
        $tagPath = $this->ui->getSelectedTreeTag($hTree);
        if ($tagPath !== '' && is_file($tagPath)) {
            return $tagPath;
        }

        $idx = $this->ui->getSelIndex($hTree);
        if ($idx >= 0 && isset($this->flatPathMap[$idx]) && is_file($this->flatPathMap[$idx])) {
            return $this->flatPathMap[$idx];
        }

        return '';
    }
}
