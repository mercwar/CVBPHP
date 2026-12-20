<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTreeNode.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbCtagsHydrator.php';

class CvbTreeBuilder
{
    public static function buildProjectCtagsTree(string $cvbphpDir): CvbTreeNode
    {
        $root           = new CvbTreeNode('proj_root', 'ProjectGroup1 (CVBPHP v1.4)', CvbTreeNode::KIND_ROOT);
        $root->expanded = true;

        $projects = array(
            'IDE Workspace (MDIForm)' => $cvbphpDir . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'IDE',
            'Runtime Engine (php)'    => $cvbphpDir . DIRECTORY_SEPARATOR . 'php',
            'Project Runner'          => $cvbphpDir . DIRECTORY_SEPARATOR . 'runtime',
        );

        // Dynamically include the active user project folder from ide_settings.dat
        if (class_exists('CvbProjectFileOps')) {
            $rel     = CvbProjectFileOps::getActiveProjectRelPath();
            $absProj = $cvbphpDir . DIRECTORY_SEPARATOR . str_replace(array('/', '\\'), DIRECTORY_SEPARATOR, $rel);
            $projDir = dirname($absProj);
            if (is_dir($projDir) && !in_array($projDir, $projects, true)) {
                $projects = array('Active Project (' . basename($projDir) . ')' => $projDir) + $projects;
            }
        }

        foreach ($projects as $projLabel => $dirPath) {
            if (!is_dir($dirPath)) {
                continue;
            }
            $projNode           = $root->addChild(new CvbTreeNode('proj_' . md5($dirPath), $projLabel, CvbTreeNode::KIND_PROJECT, $dirPath));
            $projNode->expanded = str_starts_with($projLabel, 'Active Project') || ($projLabel === 'IDE Workspace (MDIForm)');

            $files = @scandir($dirPath);
            if (!is_array($files)) {
                continue;
            }
            foreach ($files as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $full = $dirPath . DIRECTORY_SEPARATOR . $entry;
                if (!is_file($full)) {
                    continue;
                }

                $fileNode = $projNode->addChild(new CvbTreeNode('file_' . md5($full), $entry, CvbTreeNode::KIND_FILE, $full));
                foreach (CvbCtagsHydrator::extractSymbols($full) as $symNode) {
                    $fileNode->addChild($symNode);
                }
            }
        }

        return $root;
    }

    public static function buildRepoDriveTree(string $repoRootDir, int $maxDepth = 6): CvbTreeNode
    {
        $root           = new CvbTreeNode('repo_root', $repoRootDir, CvbTreeNode::KIND_ROOT, $repoRootDir);
        $root->expanded = true;
        self::populateDirectoryTree($root, $repoRootDir, 1, $maxDepth);
        return $root;
    }

    private static function populateDirectoryTree(CvbTreeNode $parent, string $dir, int $depth, int $maxDepth): void
    {
        if ($depth > $maxDepth || !is_dir($dir)) {
            return;
        }

        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return;
        }
        $dirs  = array();
        $files = array();

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
                continue;
            }
            $low = strtolower($entry);
            if (in_array($low, array('node_modules', 'vendor', '.git', '.vs', 'obj', 'x64', 'helloworld'), true)) {
                continue;
            }
            $full = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($full)) {
                array_push($dirs, array($entry, $full));
            } elseif (is_file($full)) {
                array_push($files, array($entry, $full));
            }
        }

        foreach ($dirs as $dItem) {
            list($name, $full)  = $dItem;
            $dirNode            = $parent->addChild(new CvbTreeNode('dir_' . md5($full), "[{$name}]", CvbTreeNode::KIND_FOLDER, $full));
            $dirNode->expanded  = ($depth === 1 && str_starts_with(strtolower($name), 'v'));
            self::populateDirectoryTree($dirNode, $full, $depth + 1, $maxDepth);
        }

        foreach ($files as $fItem) {
            list($name, $full) = $fItem;
            $fileNode          = $parent->addChild(new CvbTreeNode('rfile_' . md5($full), $name, CvbTreeNode::KIND_FILE, $full));
            if ($depth <= 3) {
                foreach (CvbCtagsHydrator::extractSymbols($full) as $symNode) {
                    $fileNode->addChild($symNode);
                }
            }
        }
    }

    public static function buildPropertiesTree(object $targetForm): CvbTreeNode
    {
        $name           = (string) ($targetForm->name ?? 'Form1');
        $iniPath        = (string) ($targetForm->iniPath ?? '');
        $root           = new CvbTreeNode('props_root', "{$name} (CVB.Form)", CvbTreeNode::KIND_ROOT, $iniPath);
        $root->expanded = true;

        $catAppearance           = $root->addChild(new CvbTreeNode('cat_app', 'Appearance', CvbTreeNode::KIND_FOLDER, $iniPath));
        $catAppearance->expanded = true;
        $catPosition             = $root->addChild(new CvbTreeNode('cat_pos', 'Position & State', CvbTreeNode::KIND_FOLDER, $iniPath));
        $catPosition->expanded   = true;

        $controls                = is_array($targetForm->controls ?? null) ? $targetForm->controls : array();
        $catControls             = $root->addChild(new CvbTreeNode('cat_ctrls', 'Controls (' . count($controls) . ')', CvbTreeNode::KIND_FOLDER, $iniPath));
        $catControls->expanded   = true;

        $props = is_array($targetForm->properties ?? null) ? $targetForm->properties : array();
        $geom  = is_array($targetForm->cookieData['calculated_geometry'] ?? null) ? $targetForm->cookieData['calculated_geometry'] : array();

        $catAppearance->addChild(new CvbTreeNode('p_name', '(Name) = ' . $name, CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => 'Attributes.CVB_Name')));
        $catAppearance->addChild(new CvbTreeNode('p_cap', 'Caption = ' . ($props['Caption'] ?? $name), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.Caption')));
        $catAppearance->addChild(new CvbTreeNode('p_bg', 'BackColor = ' . ($props['BackColor'] ?? '1973790'), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.BackColor')));
        $catAppearance->addChild(new CvbTreeNode('p_fg', 'ForeColor = ' . ($props['ForeColor'] ?? '16777215'), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.ForeColor')));
        $catAppearance->addChild(new CvbTreeNode('p_dm', 'DarkMode = ' . ($props['DarkMode'] ?? '1'), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.DarkMode')));

        $catPosition->addChild(new CvbTreeNode('p_left', 'Left = ' . ($geom['left'] ?? ($props['Left'] ?? 40)), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.Left')));
        $catPosition->addChild(new CvbTreeNode('p_top', 'Top = ' . ($geom['top'] ?? ($props['Top'] ?? 40)), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.Top')));
        $catPosition->addChild(new CvbTreeNode('p_w', 'ClientWidth = ' . ($geom['client_width'] ?? ($props['ClientWidth'] ?? 460)), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.ClientWidth')));
        $catPosition->addChild(new CvbTreeNode('p_h', 'ClientHeight = ' . ($geom['client_height'] ?? ($props['ClientHeight'] ?? 220)), CvbTreeNode::KIND_PROPERTY, $iniPath, 1, array('ini_key' => $name . '.ClientHeight')));
        $catPosition->addChild(new CvbTreeNode('p_ws', 'WindowState = ' . ($geom['window_state'] ?? 0), CvbTreeNode::KIND_PROPERTY, $iniPath, 1));

        foreach ($controls as $cName => $cMeta) {
            $cls   = (string) ($cMeta['win_class'] ?? 'STATIC');
            $val   = (string) ($cMeta['Text'] ?? ($cMeta['Caption'] ?? ''));
            $cLine = (int) ($cMeta['ini_line'] ?? 1);
            $cNode = $catControls->addChild(new CvbTreeNode('ctrl_' . $cName, "{$cName} [{$cls}]", CvbTreeNode::KIND_CLASS, $iniPath, $cLine));
            $rect  = is_array($cMeta['rect'] ?? null) ? $cMeta['rect'] : array('x' => 0, 'y' => 0, 'w' => 0, 'h' => 0);

            $cNode->addChild(new CvbTreeNode('ctrl_txt_' . $cName, 'Text = ' . $val, CvbTreeNode::KIND_PROPERTY, $iniPath, $cLine, array('ini_key' => $cName . '.Caption')));
            $cNode->addChild(new CvbTreeNode('ctrl_xy_' . $cName, 'Bounds = ' . $rect['x'] . ',' . $rect['y'] . ' (' . $rect['w'] . 'x' . $rect['h'] . ')', CvbTreeNode::KIND_PROPERTY, $iniPath, $cLine, array('ini_key' => $cName . '.Left')));
        }

        return $root;
    }

    public static function buildToolboxTree(): CvbTreeNode
    {
        $root           = new CvbTreeNode('tb_root', 'General Controls (CVB6)', CvbTreeNode::KIND_ROOT);
        $root->expanded = true;

        $tools = array(
            array('Pointer',       'POINTER',  'Selection & Resize Pointer'),
            array('Label',         'STATIC',   'CVB.Label (STATIC)'),
            array('TextBox',       'EDIT',     'CVB.TextBox (EDIT)'),
            array('CommandButton', 'BUTTON',   'CVB.CommandButton (BUTTON)'),
            array('CheckBox',      'BUTTON',   'CVB.CheckBox (BS_AUTOCHECKBOX)'),
            array('OptionButton',  'BUTTON',   'CVB.OptionButton (BS_AUTORADIOBUTTON)'),
            array('ListBox',       'LISTBOX',  'CVB.ListBox (LISTBOX)'),
            array('ComboBox',      'COMBOBOX', 'CVB.ComboBox (COMBOBOX)'),
            array('Frame',         'BUTTON',   'CVB.Frame (BS_GROUPBOX)'),
            array('Timer',         'TIMER',    'CVB.Timer (WM_TIMER)'),
        );

        foreach ($tools as $toolItem) {
            list($name, $winClass, $desc) = $toolItem;
            $root->addChild(new CvbTreeNode(
                'tool_' . strtolower($name),
                "{$name} - {$desc}",
                CvbTreeNode::KIND_TOOL,
'',
0,
array('control_type' => $name, 'win_class' => $winClass)
));
}
return $root;
}
}