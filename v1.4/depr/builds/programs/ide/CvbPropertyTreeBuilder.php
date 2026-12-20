<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — VB6 Property Tree Node Builder & Description Metadata
 * Location: programs\ide\CvbPropertyTreeBuilder.php
 */
final class CvbPropertyTreeBuilder
{
    private const PROP_DESCRIPTIONS = array(
        'Name'    => '(Name) - Returns the name used in code to identify an object.',
        'Caption' => 'Caption - Returns/sets the text displayed in an object\'s title bar or on the control.',
        'Left'    => 'Left - Returns/sets the distance between the left edge of an object and its container.',
        'Top'     => 'Top - Returns/sets the distance between the top edge of an object and its container.',
        'Width'   => 'Width - Returns/sets the width of an object in pixels.',
        'Height'  => 'Height - Returns/sets the height of an object in pixels.',
    );

    public function getDescription(string $propName): string
    {
        return self::PROP_DESCRIPTIONS[$propName] ?? 'Select a property to view its VB6 description.';
    }

    /**
     * @param array<string, mixed>|null $selected
     */
    public function populate(CvbWin32TreeView $tree, ?array $selected, bool $isCategorized, string $activeProp): void
    {
        $tree->clear();

        if ($selected === null) {
            $tree->insertNode(0, 'Form1 (Form)', 'root');
            return;
        }

        $name    = (string) ($selected['name'] ?? 'Control1');
        $vbType  = (string) ($selected['vbType'] ?? 'Control');
        $caption = (string) ($selected['caption'] ?? '');
        $x       = (string) ($selected['x'] ?? 0);
        $y       = (string) ($selected['y'] ?? 0);
        $w       = (string) ($selected['w'] ?? 0);
        $h       = (string) ($selected['h'] ?? 0);

        $hRoot = $tree->insertNode(0, "{$name} ({$vbType})", 'root');
        if ($hRoot === 0) {
            return;
        }

        if ($isCategorized) {
            $hAppearance = $tree->insertNode($hRoot, 'Appearance', 'cat:Appearance');
            if ($hAppearance !== 0) {
                $cMark = ($activeProp === 'Caption') ? '> ' : '';
                $tree->insertNode($hAppearance, "{$cMark}Caption: {$caption}", 'prop:Caption');
                $tree->expand($hAppearance);
            }

            $hMisc = $tree->insertNode($hRoot, 'Misc', 'cat:Misc');
            if ($hMisc !== 0) {
                $nMark = ($activeProp === 'Name') ? '> ' : '';
                $tree->insertNode($hMisc, "{$nMark}(Name): {$name}", 'prop:Name');
                $tree->expand($hMisc);
            }

            $hPosition = $tree->insertNode($hRoot, 'Position', 'cat:Position');
            if ($hPosition !== 0) {
                foreach (array('Height' => $h, 'Left' => $x, 'Top' => $y, 'Width' => $w) as $pName => $pVal) {
                    $pMark = ($activeProp === $pName) ? '> ' : '';
                    $tree->insertNode($hPosition, "{$pMark}{$pName}: {$pVal}", 'prop:' . $pName);
                }
                $tree->expand($hPosition);
            }
        } else {
            $alphaProps = array(
                'Name'    => array('(Name)', $name),
                'Caption' => array('Caption', $caption),
                'Height'  => array('Height', $h),
                'Left'    => array('Left', $x),
                'Top'     => array('Top', $y),
                'Width'   => array('Width', $w),
            );
            foreach ($alphaProps as $key => $pair) {
                $mark = ($activeProp === $key) ? '> ' : '';
                $tree->insertNode($hRoot, "{$mark}{$pair[0]}: {$pair[1]}", 'prop:' . $key);
            }
        }

        $tree->expand($hRoot);
    }

    /**
     * @param array<string, mixed>|null $selected
     */
    public function syncEditBox(?array $selected, string $activeProp, int $hwndPropVal): void
    {
        if ($selected === null || $hwndPropVal === 0) {
            return;
        }

        $val = match ($activeProp) {
            'Name'    => (string) ($selected['name'] ?? ''),
            'Caption' => (string) ($selected['caption'] ?? ''),
            'Left'    => (string) ($selected['x'] ?? 0),
            'Top'     => (string) ($selected['y'] ?? 0),
            'Width'   => (string) ($selected['w'] ?? 0),
            'Height'  => (string) ($selected['h'] ?? 0),
            default   => '',
        };
        AvisWinCtrl::setText($hwndPropVal, $val);
    }
}
