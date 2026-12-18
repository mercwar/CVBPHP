<?php
class AvisTreeRouter {
    private static string $selectedProject = '';
    private static string $selectedUnit = '';
    private static string $selectedTag = '';
    public static function handleSelection(AvisFormContext $DLL, ?int $hTree = null): array {
        $tree = AvisTree::resolveTree($hTree);
        $hItem = AvisTree::getSelectedItem($DLL, $tree);
        if ($hItem === 0) {
            return ['handled' => false];
        }
        $label = AvisTree::getItemText($DLL, $hItem, 512, $tree);
        $tag = AvisTree::getItemTag($DLL, $hItem, 2048, $tree);
        $isFolder = AvisTree::isItemFolder($DLL, $hItem, $tree);
        self::$selectedTag = $tag;
        if ($isFolder) {
            AvisTree::expand($DLL, $hItem, true, $tree);
            if (str_starts_with($tag, 'project://')) {
                self::$selectedProject = substr($tag, 10);
            }
            return [
            'handled' => true,
            'isFolder' => true,
            'label' => $label,
            'tag' => $tag,
            ];
        }
        // 1. Database-backed source unit: db://<projectName>/<unitName>
        if (str_starts_with($tag, 'db://')) {
            $trimmed = substr($tag, 5);
            $parts = explode('/', $trimmed, 2);
            $projectName = $parts[0] ?? '';
            $unitName = $parts[1] ?? '';
            if ($projectName !== '' && $unitName !== '') {
                self::$selectedProject = $projectName;
                self::$selectedUnit = $unitName;
                if (class_exists('AvisRich')) {
                    AvisRich::openUnitFromSessionDb($DLL, $projectName, $unitName);
                    $lexer = AvisRich::detectLexer($unitName);
                    if (class_exists('AvisLexilla')) {
                        AvisLexilla::applyLexerToRich($DLL, $lexer);
                    }
                }
            }
            return [
            'handled' => true,
            'kind' => 'db_unit',
            'project' => $projectName,
            'unit' => $unitName,
            'tag' => $tag,
            ];
        }
        // 2. Tracked object entry: tracker://ROOT:MW_MODS:1
        if (str_starts_with($tag, 'tracker://ROOT:')) {
            $parts = explode(':', substr($tag, 15));
            $slotId = (int)($parts[1] ?? 1);
            if (class_exists('AvisTab') && AvisTab::getTabControlHwnd() !== 0) {
                AvisTab::openTrackedRootAsTab($DLL, $slotId);
            }
            return [
            'handled' => true,
            'kind' => 'tracked_root',
            'slotId' => $slotId,
            'tag' => $tag,
            ];
        }
        // 3. Standard disk file path
        if ($tag !== '' && class_exists('AvisFio') && AvisFio::fileExists($DLL, $tag)) {
            $content = AvisFio::readAllUtf8($DLL, $tag);
            if (class_exists('AvisRich')) {
                $lexer = AvisRich::detectLexer($tag);
                AvisRich::setLexer($DLL, $lexer);
                AvisRich::setText($DLL, $content);
                if (class_exists('AvisLexilla')) {
                    AvisLexilla::applyLexerToRich($DLL, $lexer);
                }
            }
            if (class_exists('AvisTab') && AvisTab::getTabControlHwnd() !== 0) {
                $idx = AvisTab::findByPath($DLL, $tag);
                if ($idx >= 0) {
                    AvisTab::setCurSel($DLL, $idx);
                }
                else {
                    $newIdx = AvisTab::addTab($DLL, basename($tag), $tag, AvisRich::getActiveEditor());
                    if ($newIdx >= 0) {
                        AvisTab::setCurSel($DLL, $newIdx);
                    }
                }
            }
            return [
            'handled' => true,
            'kind' => 'disk_file',
            'path' => $tag,
            ];
        }
        return [
        'handled' => false,
        'label' => $label,
        'tag' => $tag,
        ];
    }
    public static function getSelectedProject(): string {
        return self::$selectedProject;
    }
    public static function getSelectedUnit(): string {
        return self::$selectedUnit;
    }
    public static function getSelectedTag(): string {
        return self::$selectedTag;
    }
}
