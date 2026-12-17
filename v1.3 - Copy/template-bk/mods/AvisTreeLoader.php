<?php
class AvisTreeLoader {
    // -------------------------------------------------------------------------
    // Native Bulk Loaders (AvisTree_LoadSpecW & AvisTree_PopulateDirW)
    // -------------------------------------------------------------------------
    public static function loadSpec(
    AvisFormContext $DLL,
    string $pipeSpec,
    ?int $hTree = null
    ): int {
        $tree = AvisTree::resolveTree($hTree);
        if ($tree === 0) {
            return 0;
        }
        $eSpec = addslashes($pipeSpec);
        return (int)$DLL->exec("AvisTree_LoadSpecW($tree, \"$eSpec\")");
    }
    public static function populateDir(
    AvisFormContext $DLL,
    int $parentItem,
    string $fullDirPath,
    string $relPrefix = '',
    ?int $hTree = null
    ): int {
        $tree = AvisTree::resolveTree($hTree);
        if ($tree === 0) {
            return 0;
        }
        $resolvedDir = class_exists('AvisFio') ? AvisFio::resolvePath($DLL, $fullDirPath) : $fullDirPath;
        $eDir = addslashes($resolvedDir);
        $ePrefix = addslashes($relPrefix);
        return (int)$DLL->exec("AvisTree_PopulateDirW($tree, $parentItem, \"$eDir\", \"$ePrefix\")");
    }
    // -------------------------------------------------------------------------
    // Database & Tracker Tree Builders (No Disk Files Required)
    // -------------------------------------------------------------------------
    /**
    * Populates the tree directly from AvisSession SQL projects and source units.
    */
    public static function populateFromSessionDb(
    AvisFormContext $DLL,
    bool $clearFirst = true,
    ?int $hTree = null
    ): int {
        $tree = AvisTree::resolveTree($hTree);
        if ($tree === 0 || !class_exists('AvisSession')) {
            return 0;
        }
        if ($clearFirst) {
            AvisTree::clear($DLL, $tree);
        }
        $workspaceNode = AvisTree::addNode($DLL, 0, 'Session Workspace (SQL)', 'session://workspace', true, $tree);
        $projects = AvisSession::listProjects($DLL);
        $totalNodes = 0;
        foreach ($projects as $project) {
            $projName = (string)($project['project_name'] ?? '');
            if ($projName === '') {
                continue;
            }
            $projNode = AvisTree::addNode(
            $DLL,
            $workspaceNode,
            $projName,
            'project://' . $projName,
            true,
            $tree
            );
            $totalNodes++;
            $units = AvisSession::loadProjectUnits($DLL, $projName);
            foreach ($units as $unit) {
                $unitName = (string)($unit['unit_name'] ?? '');
                if ($unitName === '') {
                    continue;
                }
                $tag = "db://{$projName
            }
            /{$unitName
        }
        ";
        AvisTree::addNode($DLL, $projNode, $unitName, $tag, false, $tree);
        $totalNodes++;
    }
    AvisTree::expand($DLL, $projNode, true, $tree);
}

AvisTree::expand($DLL, $workspaceNode, true, $tree);
return $totalNodes;
}

/**
* Appends a live branch showing all active handles registered in AvisTracker.
*/
public static function appendTrackedObjectsBranch(
AvisFormContext $DLL,
?int $hTree = null
): int {
    $tree = AvisTree::resolveTree($hTree);
    if ($tree === 0 || !class_exists('AvisTracker')) {
        return 0;
    }
    $rootNode = AvisTree::addNode($DLL, 0, 'Tracked Objects', 'tracker://root', true, $tree);
    $handles = AvisTracker::getAllTrackedHandles();
    $count = 0;
    foreach ($handles as $key => $info) {
        $label = is_array($info)
        ? $key . ' -> ' . ($info['rootDir'] ?? $info['path'] ?? json_encode($info))
        : $key . ' (0x' . dechex((int)$info) . ')';
        AvisTree::addNode($DLL, $rootNode, $label, 'tracker://' . $key, false, $tree);
        $count++;
    }
    AvisTree::expand($DLL, $rootNode, true, $tree);
    return $count;
}

}
