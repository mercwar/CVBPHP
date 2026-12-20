<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . 'CvbCookieStore.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbProjectRunner.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbProjectFileOps.php';

class CvbProjectSession
{
    public static function washAllWorkspaceWindows(object $ideForm): void
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);

        // 1. Destroy all open Scintilla Code Windows, Form Designers & Window Browser
        if (isset($ideForm->runtimeChildWindows) && is_array($ideForm->runtimeChildWindows)) {
            foreach (array_keys($ideForm->runtimeChildWindows) as $hChild) {
                $winObj = $ideForm->runtimeChildWindows[$hChild];
                if (method_exists($winObj, 'saveCookie')) {
                    $winObj->saveCookie();
                }
                unset($ideForm->runtimeChildWindows[$hChild]);
                if ($hwndClient !== 0) {
                    $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, 0x0221, (int) $hChild, 0)); // WM_MDIDESTROY
                } elseif ($bridge->callWin32('user32.dll', 'IsWindow', array((int) $hChild)) !== 0) {
                    $bridge->callWin32('user32.dll', 'DestroyWindow', array((int) $hChild));
                }
            }
            $ideForm->runtimeChildWindows = array();
        }

        // 2. Destroy all running project child forms
        foreach (CvbProjectRunner::$runningChildForms as $oldChild) {
            if ($oldChild->hwnd !== 0 && $bridge->callWin32('user32.dll', 'IsWindow', array($oldChild->hwnd)) !== 0) {
                $oldChild->saveCookie();
                if ($hwndClient !== 0) {
                    $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, 0x0221, $oldChild->hwnd, 0));
                } else {
                    $bridge->callWin32('user32.dll', 'DestroyWindow', array($oldChild->hwnd));
                }
                $oldChild->hwnd = 0;
            }
        }
        CvbProjectRunner::$runningChildForms = array();
        $ideForm->runtimeChildForms          = array();
        $ideForm->runtimeChildCtrls          = array();
        $ideForm->activeEditorFile           = '';

        if (class_exists('CvbFormDesignerWindow')) {
            CvbFormDesignerWindow::$activeDesigner = null;
        }
        if (class_exists('CvbWindowTracker')) {
            foreach (array_keys(CvbWindowTracker::$windows) as $k) {
                CvbWindowTracker::unregister($bridge, $k);
            }
        }
    }

    public static function saveFullSnapshot(object $ideForm): void
    {
        $bridge  = $ideForm->bridge;
        $rectPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        $ptPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(8));

        $sidebarSnapshot = array(
            'active_mask'   => 0x07,
            'sidebar_width' => 295,
            'trees'         => array(),
        );

        if (isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
            $sb                               = $ideForm->tabSidebar;
            $sidebarSnapshot['active_mask']   = $sb->activeMask;
            $sidebarSnapshot['sidebar_width'] = $sb->sidebarWidth;

            foreach ($sb->panels as $panel) {
                $selNode  = $panel->getSelectedNode();
                $expanded = array();
                if ($panel->rootNode !== null) {
                    self::collectExpandedNodeIds($panel->rootNode, $expanded);
                }
                $sidebarSnapshot['trees'][$panel->panelKey] = array(
                    'attached'     => $panel->attached,
                    'selected_id'  => ($selNode !== null) ? $selNode->id : '',
                    'selected_tag' => $panel->getSelectedTagPath(),
                    'expanded_ids' => $expanded,
                );
            }
        }

        $activeFile = (string) ($ideForm->activeEditorFile ?? '');
        $runningIds = array();
        foreach (CvbProjectRunner::$runningChildForms as $rName => $rForm) {
            if ($rForm->hwnd !== 0 && $bridge->callWin32('user32.dll', 'IsWindow', array($rForm->hwnd)) !== 0) {
                $rForm->saveCookie();
                array_push($runningIds, $rName);
            }
        }

        $ideForm->cookieData['project_snapshot'] = array(
            'saved_at_utc'        => gmdate('Y-m-d\TH:i:s\Z'),
            'active_user_project' => CvbProjectFileOps::getActiveProjectRelPath(),
            'active_editor_file'  => $activeFile,
            'running_forms'       => $runningIds,
            'tab_dock_sidebar'    => $sidebarSnapshot,
        );

        CvbCookieStore::saveLiveFormToFile($ideForm, $bridge, $rectPtr, $ptPtr);

        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($ptPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
    }

    public static function restoreFullSnapshot(object $ideForm): void
    {
        $snap   = is_array($ideForm->cookieData['project_snapshot'] ?? null) ? $ideForm->cookieData['project_snapshot'] : array();
        $sbSnap = is_array($snap['tab_dock_sidebar'] ?? null) ? $snap['tab_dock_sidebar'] : array();

        if (isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
            $sb        = $ideForm->tabSidebar;
            $savedMask = isset($sbSnap['active_mask']) ? (int) $sbSnap['active_mask'] : $sb->activeMask;
            if (isset($sbSnap['sidebar_width']) && (int) $sbSnap['sidebar_width'] >= 180) {
                $sb->sidebarWidth = (int) $sbSnap['sidebar_width'];
            }

            $treesMeta = is_array($sbSnap['trees'] ?? null) ? $sbSnap['trees'] : array();
            foreach ($sb->panels as $panel) {
                $pMeta = is_array($treesMeta[$panel->panelKey] ?? null) ? $treesMeta[$panel->panelKey] : array();
                $exp   = is_array($pMeta['expanded_ids'] ?? null) ? $pMeta['expanded_ids'] : array();
                if ($panel->rootNode !== null && !empty($exp)) {
                    self::applyExpandedNodeIds($panel->rootNode, $exp);
                    $panel->renderNodeTree($panel->rootNode);
                }
            }

            $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
            $rectPtr   = (int) $ideForm->bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
            [$fw, $fh] = $ideForm->bridge->eventLoop->dragSizer->readClientSize($hwndFrame, $rectPtr);
            $sb->setMask($savedMask, $fw, $fh);
            $ideForm->bridge->eventLoop->hitRouter->syncMdiClientToFrame(
                $hwndFrame,
                (int) ($ideForm->hwndMdiClient ?? 0),
                $rectPtr,
                $ideForm
            );
            $ideForm->bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
        }

        $savedFile = (string) ($snap['active_editor_file'] ?? '');
        if ($savedFile !== '' && is_file($savedFile) && class_exists('CvbCodeEditorWindow')) {
            CvbCodeEditorWindow::openFileWindow($ideForm, $savedFile, 1);
        }
    }

    public static function openProjectProcIni(object $ideForm, string $procIniPath): ?object
    {
        if (!is_file($procIniPath)) {
            return null;
        }

        $cvbphpRoot = dirname(__DIR__);
        $normRoot   = rtrim(str_replace('/', '\\', $cvbphpRoot), '\\') . '\\';
        $normTarget = str_replace('/', '\\', $procIniPath);
        $relPath    = str_starts_with(strtolower($normTarget), strtolower($normRoot))
            ? substr($normTarget, strlen($normRoot))
            : $normTarget;

        CvbProjectFileOps::setActiveProjectRelPath($relPath);

        // Wash all previous open windows, designers, editors, and running child forms
        self::washAllWorkspaceWindows($ideForm);

        $launched = CvbProjectRunner::runActiveProjectInMdi($ideForm);
        if ($launched !== null && isset($ideForm->tabSidebar) && $ideForm->tabSidebar instanceof CvbTabDockSidebar) {
            $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
            $ideForm->tabSidebar->hydrateAllTrees($hwndFrame, $launched);
        }

        $formBase   = $launched ? $launched->name : pathinfo($procIniPath, PATHINFO_FILENAME);
        $codeBehind = dirname($procIniPath) . DIRECTORY_SEPARATOR . $formBase . '.code.php';
        if (is_file($codeBehind) && class_exists('CvbCodeEditorWindow')) {
            CvbCodeEditorWindow::openFileWindow($ideForm, $codeBehind, 1);
        }
        if (class_exists('CvbWindowBrowser')) {
            CvbWindowBrowser::refreshIcons($ideForm->bridge);
        }

        self::saveFullSnapshot($ideForm);
        return $launched;
    }

    public static function promptOpenProjectDialog(object $ideForm): ?object
    {
        $selected = CvbProjectFileOps::promptOpenProjectDialog($ideForm);
        return ($selected !== '') ? self::openProjectProcIni($ideForm, $selected) : null;
    }

    public static function createAndOpenNewProject(object $ideForm): ?object
    {
        $procPath = CvbProjectFileOps::scaffoldNewProjectFiles();
        return self::openProjectProcIni($ideForm, $procPath);
    }

    /**
     * @param array<int, string> $outIds
     */
    private static function collectExpandedNodeIds(CvbTreeNode $node, array &$outIds): void
    {
        if ($node->expanded) {
            array_push($outIds, $node->id);
        }
        foreach ($node->children as $child) {
            self::collectExpandedNodeIds($child, $outIds);
        }
    }

    /**
     * @param array<int, string> $expandedIds
     */
    private static function applyExpandedNodeIds(CvbTreeNode $node, array $expandedIds): void
    {
        $node->expanded = in_array($node->id, $expandedIds, true);
foreach ($node->children as $child) {
self::applyExpandedNodeIds($child, $expandedIds);
}
}
}