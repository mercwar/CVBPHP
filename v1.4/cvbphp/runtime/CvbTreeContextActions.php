<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTreeCommandHandlers.php';

class CvbTreeContextActions
{
    public static function handleTreeRightClick(object $ideForm, CvbTreeEngine $panel, int $screenX, int $screenY): bool
    {
        $bridge = $ideForm->bridge;
        $node   = $panel->getSelectedNode();

        $hPopup = (int) $bridge->callRedist('avis_menu.dll', 'AvisMenu_CreatePopup', array());
        if ($hPopup === 0) {
            return false;
        }

        $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9001, '&Search / Filter This Tree...', 0));
        $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9002, '&Refresh Tree', 0));
        $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendSeparator', array($hPopup));

        if ($panel->panelKey === 'properties') {
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9101, '&Goto Property Line in .INI File', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendSeparator', array($hPopup));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9102, 'Sort: &Categorized (VB6)', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9103, 'Sort: &Alphabetic (A-Z)', 0));
        } elseif ($panel->panelKey === 'toolbox') {
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9201, '&Place Control on Form Designer', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9202, '&Open Form Designer for Active Project', 0));
        } elseif ($panel->panelKey === 'project') {
            $ext = ($node !== null && $node->filePath !== '') ? strtolower(pathinfo($node->filePath, PATHINFO_EXTENSION)) : '';
            if ($node !== null && str_ends_with(strtolower($node->filePath), '.proc.ini')) {
                $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9301, 'Open &Form Designer', 0));
                $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9302, '&Run Form in MDI Workspace', 0));
                $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9303, '&Pack Project Folder (.zip)', 0));
            } elseif ($ext === 'ini') {
                $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9301, 'Open &Form Designer', 0));
                $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9304, 'Edit &INI Source Window', 0));
            } else {
                $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9304, '&Open in Code / Resource Window', 0));
            }
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9305, 'Open &Win 3.1 Window Browser', 0));
        } elseif ($panel->panelKey === 'drive') {
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9401, '&Open File in Individual Window', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9301, 'Open in &Form Designer (.ini)', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendSeparator', array($hPopup));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9402, 'New &File in Folder...', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9403, 'New &Subfolder...', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9404, '&Duplicate File (AvisFio)', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9405, '&Pack to .ZIP (AvisZip)', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9406, '&Extract .ZIP Here (AvisZip)', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendSeparator', array($hPopup));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9407, '&Delete File (AvisFio)', 0));
            $bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', array($hPopup, 9408, 'Show in Windows &Explorer', 0));
        }

        $hwndFrame = (int) ($ideForm->hwndMdiFrame ?? $ideForm->hwnd);
        $bridge->callWin32('user32.dll', 'SetForegroundWindow', array($hwndFrame));

        $picked = (int) $bridge->callRedist('avis_menu.dll', 'AvisMenu_ShowContextMenu', array(
            $hPopup,
            $hwndFrame,
            $screenX,
            $screenY,
        ));
        $bridge->callRedist('avis_menu.dll', 'AvisMenu_Destroy', array($hPopup));

        if ($picked >= 9000) {
            return CvbTreeCommandHandlers::execute($ideForm, $panel, $node, $picked);
        }

        return true;
    }
}
