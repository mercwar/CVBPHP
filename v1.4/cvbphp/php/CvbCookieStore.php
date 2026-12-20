<?php
declare(strict_types=1);

class CvbCookieStore
{
    public const FORMAT_VERSION = 'CVBPHP-RUNTIME-CVBF-1.4';

    public const STATE_NORMAL    = 0;
    public const STATE_MINIMIZED = 1;
    public const STATE_MAXIMIZED = 2;

    /**
     * Reads the .cvbf cookie file from disk and merges defaults including window_state
     * and the unified project_snapshot (4-bit tab mask, tree states, active editor file).
     *
     * @return array<string, mixed>
     */
    public static function loadFromFile(string $cookiePath, string $formName): array
    {
        $raw     = is_file($cookiePath) ? (string) file_get_contents($cookiePath) : '';
        $decoded = ($raw !== '') ? json_decode($raw, true) : null;
        $cookie  = is_array($decoded) ? $decoded : array();

        if (!is_array($cookie['cookie_header'] ?? null)) {
            $cookie['cookie_header'] = array(
                'format'    => self::FORMAT_VERSION,
                'form_name' => $formName,
            );
        }

        if (!is_array($cookie['mdi_frame_geometry'] ?? null)) {
            $cookie['mdi_frame_geometry'] = array(
                'left'         => 100,
                'top'          => 80,
                'width'        => 1120,
                'height'       => 720,
                'window_state' => self::STATE_NORMAL,
            );
        } elseif (!isset($cookie['mdi_frame_geometry']['window_state'])) {
            $cookie['mdi_frame_geometry']['window_state'] = self::STATE_NORMAL;
        }

        if (!is_array($cookie['calculated_geometry'] ?? null)) {
            $cookie['calculated_geometry'] = array(
                'left'          => 40,
                'top'           => 40,
                'client_width'  => 420,
                'client_height' => 220,
                'outer_width'   => 436,
                'outer_height'  => 279,
                'window_state'  => self::STATE_NORMAL,
            );
        } elseif (!isset($cookie['calculated_geometry']['window_state'])) {
            $cookie['calculated_geometry']['window_state'] = self::STATE_NORMAL;
        }

        if (!is_array($cookie['controls'] ?? null)) {
            $cookie['controls'] = array();
        }

        if (!is_array($cookie['project_snapshot'] ?? null)) {
            $cookie['project_snapshot'] = array(
                'saved_at_utc'        => '',
                'active_user_project' => 'data\\TestPad\\frmTestPad.proc.ini',
                'active_editor_file'  => '',
                'running_forms'       => array(),
                'tab_dock_sidebar'    => array(
                    'active_mask'   => 0x07,
                    'sidebar_width' => 295,
                    'trees'         => array(),
                ),
            );
        }

        return $cookie;
    }

    /**
     * Captures live window_state (0=Normal, 1=Minimized, 2=Maximized), normal coordinates,
     * live control values, and the attached 4-bit tab/tree snapshot into the .cvbf cookie.
     */
    public static function saveLiveFormToFile(object $form, CvbWin32Bridge $bridge, int $rectPtr, int $ptPtr): void
    {
        $cookiePath = (string) ($form->cookiePath ?? '');
        if ($cookiePath === '') {
            return;
        }

        $cookie = is_array($form->cookieData ?? null) ? $form->cookieData : array();
        $cookie['cookie_header'] = array(
            'format'     => self::FORMAT_VERSION,
            'form_name'  => $form->name,
            'updated_at' => gmdate('c'),
        );

        // 1. Capture live MDI Parent Frame window_state & normal bounds
        $hwndFrame = (int) ($form->hwndMdiFrame ?? 0);
        if ($hwndFrame !== 0 && $bridge->callWin32('user32.dll', 'IsWindow', array($hwndFrame)) !== 0) {
            $fState = self::detectWindowState($bridge, $hwndFrame);
            $prevF  = is_array($cookie['mdi_frame_geometry'] ?? null) ? $cookie['mdi_frame_geometry'] : array();

            if ($fState === self::STATE_NORMAL) {
                [$fLeft, $fTop, $fW, $fH] = $bridge->eventLoop->dragSizer->readWindowRect($hwndFrame, $rectPtr);
                $cookie['mdi_frame_geometry'] = array(
                    'left'         => $fLeft,
                    'top'          => $fTop,
                    'width'        => max(480, $fW),
                    'height'       => max(320, $fH),
                    'window_state' => self::STATE_NORMAL,
                );
            } else {
                $cookie['mdi_frame_geometry'] = array(
                    'left'         => (int) ($prevF['left'] ?? 100),
                    'top'          => (int) ($prevF['top'] ?? 80),
                    'width'        => max(480, (int) ($prevF['width'] ?? 1120)),
                    'height'       => max(320, (int) ($prevF['height'] ?? 720)),
                    'window_state' => $fState,
                );
            }
        }

        // 2. Capture live MDI Child Document window_state & normal parent-local bounds
        if ($form->hwnd !== 0 && $bridge->callWin32('user32.dll', 'IsWindow', array($form->hwnd)) !== 0) {
            $cState = self::detectWindowState($bridge, $form->hwnd);
            $prevC  = is_array($cookie['calculated_geometry'] ?? null) ? $cookie['calculated_geometry'] : array();

            if ($cState === self::STATE_NORMAL) {
                [$cLeft, $cTop, $cOuterW, $cOuterH] = $bridge->eventLoop->dragSizer->readLocalWindowRect($form->hwnd, $rectPtr, $ptPtr);
                [$cClientW, $cClientH]              = $bridge->eventLoop->dragSizer->readClientSize($form->hwnd, $rectPtr);

                $cookie['calculated_geometry'] = array(
                    'left'          => $cLeft,
                    'top'           => $cTop,
                    'client_width'  => max(120, $cClientW),
                    'client_height' => max(80, $cClientH),
                    'outer_width'   => max(180, $cOuterW),
                    'outer_height'  => max(120, $cOuterH),
                    'window_state'  => self::STATE_NORMAL,
                );
            } else {
                $cookie['calculated_geometry'] = array(
                    'left'          => (int) ($prevC['left'] ?? 40),
                    'top'           => (int) ($prevC['top'] ?? 40),
                    'client_width'  => max(120, (int) ($prevC['client_width'] ?? 420)),
                    'client_height' => max(80, (int) ($prevC['client_height'] ?? 220)),
                    'outer_width'   => max(180, (int) ($prevC['outer_width'] ?? 436)),
                    'outer_height'  => max(120, (int) ($prevC['outer_height'] ?? 279)),
                    'window_state'  => $cState,
                );
            }
        }

        // 3. Sync & persist all live control values + coordinates
        if (!is_array($cookie['controls'] ?? null)) {
            $cookie['controls'] = array();
        }

        foreach ($form->controls as $ctrlName => $ctrlInfo) {
            if (($ctrlInfo['win_class'] ?? '') === 'EDIT') {
                $bridge->syncControlTextFromWin32($form, $ctrlName);
            }

            $liveVal = (string) ($form->controls[$ctrlName]['Text'] ?? ($form->controls[$ctrlName]['Caption'] ?? ''));
            $cookie['controls'][$ctrlName] = array(
                'win_class' => (string) ($ctrlInfo['win_class'] ?? 'STATIC'),
                'proc_id'   => (int) ($ctrlInfo['proc_id'] ?? 0),
                'rect'      => is_array($ctrlInfo['rect'] ?? null) ? $ctrlInfo['rect'] : array('x' => 20, 'y' => 20, 'w' => 140, 'h' => 28),
                'value'     => $liveVal,
            );
        }

        // 4. Automatically sync live 4-bit tab mask & tree states if tabSidebar is attached
        if (isset($form->tabSidebar) && $form->tabSidebar instanceof CvbTabDockSidebar) {
            $sb        = $form->tabSidebar;
            $treesMeta = array();
            foreach ($sb->panels as $panel) {
                $selNode    = $panel->getSelectedNode();
                $expanded   = array();
                if ($panel->rootNode !== null) {
                    self::collectExpandedIds($panel->rootNode, $expanded);
                }
                $treesMeta[$panel->panelKey] = array(
                    'attached'     => $panel->attached,
                    'selected_id'  => ($selNode !== null) ? $selNode->id : '',
                    'selected_tag' => $panel->getSelectedTagPath(),
                    'expanded_ids' => $expanded,
                );
            }

            $prevSnap = is_array($cookie['project_snapshot'] ?? null) ? $cookie['project_snapshot'] : array();
            $cookie['project_snapshot'] = array_merge($prevSnap, array(
                'saved_at_utc'       => gmdate('Y-m-d\TH:i:s\Z'),
                'active_editor_file' => (string) ($form->activeEditorFile ?? ($prevSnap['active_editor_file'] ?? '')),
                'tab_dock_sidebar'   => array(
                    'active_mask'   => $sb->activeMask,
                    'sidebar_width' => $sb->sidebarWidth,
                    'trees'         => $treesMeta,
                ),
            ));
        }

        $form->cookieData = $cookie;
        $encoded          = (string) json_encode($cookie, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents($cookiePath, str_replace("\n", "\r\n", $encoded) . "\r\n", LOCK_EX);
    }

    /**
     * @param array<int, string> $outIds
     */
    private static function collectExpandedIds(CvbTreeNode $node, array &$outIds): void
    {
        if ($node->expanded) {
            $outIds[] = $node->id;
        }
        foreach ($node->children as $child) {
            self::collectExpandedIds($child, $outIds);
        }
    }

    private static function detectWindowState(CvbWin32Bridge $bridge, int $hwnd): int
    {
        if ($bridge->callWin32('user32.dll', 'IsZoomed', array($hwnd)) !== 0) {
            return self::STATE_MAXIMIZED;
        }
if ($bridge->callWin32('user32.dll', 'IsIconic', array($hwnd)) !== 0) {
return self::STATE_MINIMIZED;
}
return self::STATE_NORMAL;
}
}