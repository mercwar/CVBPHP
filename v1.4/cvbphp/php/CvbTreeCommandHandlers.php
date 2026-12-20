<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbCodeEditorWindow.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbFormDesignerWindow.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWindowBrowser.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbMenuFileNav.php';

class CvbTreeCommandHandlers
{
    public static string $propertiesSortMode = 'categorized';

    public static function execute(object $ideForm, CvbTreeEngine $panel, ?CvbTreeNode $node, int $cmd): bool
    {
        $bridge    = $ideForm->bridge;
        $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);

        // 1. Common Search & Refresh
        if ($cmd === 9001) {
            self::filterTreeByInputBox($ideForm, $panel);
            return true;
        }
        if ($cmd === 9002) {
            if (isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
                $ideForm->tabSidebar->hydrateAllTrees($hwndFrame, CvbFormDesignerWindow::$activeDesigner);
            }
            return true;
        }

        // 2. Properties Window Commands (Goto Line + Sort)
        if ($cmd === 9101) {
            self::gotoSelectedPropertyLine($ideForm, $node);
            return true;
        }
        if ($cmd === 9102 || $cmd === 9103) {
            self::$propertiesSortMode = ($cmd === 9103) ? 'alpha' : 'categorized';
            $target = CvbFormDesignerWindow::$activeDesigner;
            if ($target !== null && isset($ideForm->tabSidebar)) {
                $ideForm->tabSidebar->refreshPropertiesForForm($target);
            }
            return true;
        }

        // 3. Toolbox Commands
        if ($cmd === 9201) {
            $tool = ($node !== null && isset($node->meta['control_type'])) ? (string) $node->meta['control_type'] : 'CommandButton';
            if (!CvbFormDesignerWindow::placeToolOnActiveDesigner($ideForm, $tool)) {
                $bridge->callWin32('user32.dll', 'MessageBoxA', array(
                    $hwndFrame,
                    'Open a Form Designer first (right-click a .ini or .proc.ini -> Open Form Designer).',
                    'Toolbox Placement',
                    64,
                ));
            }
            return true;
        }
        if ($cmd === 9202) {
            $rel  = CvbProjectFileOps::getActiveProjectRelPath();
            $full = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $rel);
            CvbFormDesignerWindow::openDesignerForIni($ideForm, $full);
            CvbWindowBrowser::refreshIcons($bridge);
            return true;
        }

        // 4. Project & Designer Commands
        if ($cmd === 9301 && $node !== null && $node->filePath !== '') {
            CvbFormDesignerWindow::openDesignerForIni($ideForm, $node->filePath);
            CvbWindowBrowser::refreshIcons($bridge);
            return true;
        }
        if ($cmd === 9302 && $node !== null && is_file($node->filePath)) {
            CvbProjectSession::openProjectProcIni($ideForm, $node->filePath);
            CvbWindowBrowser::refreshIcons($bridge);
            return true;
        }
        if ($cmd === 9303 && $node !== null && $node->filePath !== '') {
            $dir = is_dir($node->filePath) ? $node->filePath : dirname($node->filePath);
            self::packPathWithAvisZip($bridge, $dir, $hwndFrame);
            return true;
        }
        if (($cmd === 9304 || $cmd === 9401) && $node !== null && is_file($node->filePath)) {
            CvbCodeEditorWindow::openFileWindow($ideForm, $node->filePath, $node->line);
            CvbWindowBrowser::refreshIcons($bridge);
            return true;
        }
        if ($cmd === 9305) {
            CvbWindowBrowser::openOrRefresh($ideForm);
            return true;
        }

        // 5. Repo Drive Explorer Operations via avis_fio.dll & avis_zip.dll
        return self::executeDriveFileCommand($ideForm, $node, $cmd, $hwndFrame);
    }

    private static function executeDriveFileCommand(object $ideForm, ?CvbTreeNode $node, int $cmd, int $hwndFrame): bool
    {
        $bridge  = $ideForm->bridge;
        $baseDir = ($node !== null && $node->filePath !== '')
            ? (is_dir($node->filePath) ? $node->filePath : dirname($node->filePath))
            : dirname(__DIR__);

        if ($cmd === 9402) {
            // New File via Save As prompt inside target directory
            $filter  = "PHP File (*.php)\0*.php\0INI Form (*.ini)\0*.ini\0All Files (*.*)\0*.*\0\0";
            $newFile = CvbMenuFileNav::runCommonFileDialog($ideForm, true, $filter, $baseDir, 'Create New File');
            if ($newFile !== '') {
                $stub = str_ends_with(strtolower($newFile), '.ini')
                    ? "[Attributes]\r\nCVB_Name=Form1\r\n"
                    : "<?php\r\ndeclare(strict_types=1);\r\n\r\n";
                $bridge->callRedist('avis_fio.dll', 'AvisFio_WriteAllUtf8A', array($newFile, $stub, strlen($stub)));
                $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
                CvbCodeEditorWindow::openFileWindow($ideForm, $newFile, 1);
                CvbWindowBrowser::refreshIcons($bridge);
            }
            return true;
        }

        if ($cmd === 9403) {
            // New Subfolder via Save prompt (enter new folder name)
            $filter = "Folder Name\0*.*\0\0";
            $subDir = CvbMenuFileNav::runCommonFileDialog($ideForm, true, $filter, $baseDir, 'Create New Subfolder (Type Folder Name)');
            if ($subDir !== '') {
                $bridge->callRedist('avis_fio.dll', 'AvisFio_MakeDirA', array($subDir));
                $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
            }
            return true;
        }

        if ($node === null || $node->filePath === '') {
            return true;
        }

        if ($cmd === 9404 && is_file($node->filePath)) {
            $copyPath = $node->filePath . '.bak_' . date('His');
            $bridge->callRedist('avis_fio.dll', 'AvisFio_CopyFileA', array($node->filePath, $copyPath, 1));
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
        } elseif ($cmd === 9405) {
            self::packPathWithAvisZip($bridge, $node->filePath, $hwndFrame);
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
        } elseif ($cmd === 9406 && is_file($node->filePath) && str_ends_with(strtolower($node->filePath), '.zip')) {
            $outDir = dirname($node->filePath) . DIRECTORY_SEPARATOR . pathinfo($node->filePath, PATHINFO_FILENAME) . '_extracted';
            $logPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(1024));
            $bridge->callRedist('avis_zip.dll', 'AvisZip_ExtractA', array($node->filePath, $outDir, $logPtr, 1024));
            $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($logPtr));
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
        } elseif ($cmd === 9407 && is_file($node->filePath)) {
            $bridge->callRedist('avis_fio.dll', 'AvisFio_DeleteFileA', array($node->filePath));
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame);
        } elseif ($cmd === 9408) {
            $target = str_replace('/', '\\', $node->filePath);
            $bridge->callWin32('shell32.dll', 'ShellExecuteA', array($hwndFrame, 'open', 'explorer.exe', '/select,"' . $target . '"', '', 1));
        }

        return true;
    }

    public static function gotoSelectedPropertyLine(object $ideForm, ?CvbTreeNode $node): void
    {
        $designer = CvbFormDesignerWindow::$activeDesigner;
        $iniPath  = ($node !== null && $node->filePath !== '') ? $node->filePath : ($designer ? $designer->iniPath : '');
        if ($iniPath === '' || !is_file($iniPath)) {
            return;
        }

        $line    = ($node !== null && $node->line > 0) ? $node->line : 1;
        $lineMap = CvbFormDesignerWindow::scanIniLineNumbers($iniPath);

        if ($node !== null && $line <= 1) {
            if (isset($node->meta['ini_key']) && isset($lineMap[(string) $node->meta['ini_key']])) {
                $line = (int) $lineMap[(string) $node->meta['ini_key']];
            } elseif (str_starts_with($node->id, 'ctrl_')) {
                $cName = substr($node->id, 5);
                if (isset($lineMap[$cName])) {
                    $line = (int) $lineMap[$cName];
                }
            }
        }

        CvbCodeEditorWindow::openFileWindow($ideForm, $iniPath, $line);
        CvbWindowBrowser::refreshIcons($ideForm->bridge);
    }

    private static function packPathWithAvisZip(CvbWin32Bridge $bridge, string $sourcePath, int $hwndFrame): void
    {
        $zipOut = rtrim($sourcePath, '\\/') . '_' . date('His') . '.zip';
        $logPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(1024));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($logPtr, 1024));
        $ok = (int) $bridge->callRedist('avis_zip.dll', 'AvisZip_PackA', array($sourcePath, $zipOut, $logPtr, 1024));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($logPtr));

        if ($ok !== 0) {
            $bridge->callWin32('user32.dll', 'MessageBoxA', array($hwndFrame, 'Packed archive to: ' . $zipOut, 'AvisZip Pack Complete', 64));
        }
    }

    private static function filterTreeByInputBox(object $ideForm, CvbTreeEngine $panel): void
    {
        if ($panel->rootNode === null) {
            return;
        }
        $query = trim($ideForm->bridge->syncControlTextFromWin32($ideForm, 'txtCodePreview'));
		if ($query === '' || strlen($query) > 48 || str_contains($query, "\n")) {
$hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
$ideForm->tabSidebar->hydrateAllTrees($hwndFrame, CvbFormDesignerWindow::$activeDesigner);
$ideForm->bridge->pushControlTextToWin32($ideForm, 'lblActiveDoc', 'Tree filter cleared (type a single-line keyword in the editor box & click Search to filter).');
return;
}
$filtered = self::cloneFilteredNode($panel->rootNode, strtolower($query));
if ($filtered !== null) {
$panel->renderNodeTree($filtered);
$ideForm->bridge->pushControlTextToWin32($ideForm, 'lblActiveDoc', "Filtered [{$panel->panelKey}] by: {$query}");
}
}
private static function cloneFilteredNode(CvbTreeNode $node, string $needle): ?CvbTreeNode
{
$matchedChildren = array();
foreach ($node->children as $child) {
$sub = self::cloneFilteredNode($child, $needle);
if ($sub !== null) {
array_push($matchedChildren, $sub);
}
}
$selfMatch = str_contains(strtolower($node->label), $needle) || str_contains(strtolower($node->filePath), $needle);
if ($selfMatch || !empty($matchedChildren) || $node->kind === CvbTreeNode::KIND_ROOT) {
$copy           = new CvbTreeNode($node->id, $node->label, $node->kind, $node->filePath, $node->line, $node->meta);
$copy->expanded = true;
$copy->children = $matchedChildren;
return $copy;
}
return null;
}
}