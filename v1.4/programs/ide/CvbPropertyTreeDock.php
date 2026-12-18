<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Right-Dock Property Inspector TreeView
 * Location: programs\ide\CvbPropertyTreeDock.php
 */
final class CvbPropertyTreeDock
{
    public const TREE_PROPERTIES = 402;

    public int $hwndTree = 0;
    private string $activeProp = 'Caption';

    public function create(int $hwndFrame, int $x, int $y, int $w, int $h): int
    {
        $this->hwndTree = AvisTree::create($hwndFrame, self::TREE_PROPERTIES, $x, $y, $w, $h, 1);
        AvisTracker::bind('TREE_PROPERTIES', $this->hwndTree);
        return $this->hwndTree;
    }

    public function resize(int $x, int $y, int $w, int $h): void
    {
        if ($this->hwndTree !== 0) {
            AvisTree::resize($this->hwndTree, $x, $y, $w, $h);
        }
    }

    public function getSelectedPropertyName(): string
    {
        if ($this->hwndTree !== 0) {
            $tag = AvisTree::getSelectedTag($this->hwndTree);
            if (str_starts_with($tag, 'prop:')) {
                $this->activeProp = substr($tag, 5);
            }
        }
        return $this->activeProp;
    }

    /**
     * @param array<string, mixed>|null $selected
     */
    public function syncFromSelection(?array $selected, int $hwndPropVal): bool
    {
        if ($this->hwndTree === 0) {
            return false;
        }
        $tag = AvisTree::getSelectedTag($this->hwndTree);
        if (!str_starts_with($tag, 'prop:')) {
            return false;
        }
        $this->activeProp = substr($tag, 5);
        $this->syncEditValue($selected, $hwndPropVal);
        return true;
    }

    /**
     * @param array<string, mixed>|null $selected
     */
    public function rebuild(?array $selected, int $hwndPropVal): void
    {
        if ($this->hwndTree === 0) {
            return;
        }

        AvisTree::clear($this->hwndTree);

        if ($selected === null) {
            AvisTree::addRoot($this->hwndTree, '(No Control Selected)', '', 0);
            return;
        }

        $name    = (string) ($selected['name'] ?? 'Control1');
        $vbType  = (string) ($selected['vbType'] ?? 'Control');
        $caption = (string) ($selected['caption'] ?? '');
        $x       = (string) ($selected['x'] ?? 0);
        $y       = (string) ($selected['y'] ?? 0);
        $w       = (string) ($selected['w'] ?? 0);
        $h       = (string) ($selected['h'] ?? 0);

        $hRoot = AvisTree::addRoot($this->hwndTree, "{$name} ({$vbType})", 'root', 1);
        if ($hRoot === 0) {
            return;
        }

        // Identity Group
        $hIdentity = AvisTree::addChild($this->hwndTree, $hRoot, 'Identity', 'group:Identity', 1);
        if ($hIdentity !== 0) {
            AvisTree::addChild($this->hwndTree, $hIdentity, "Name: {$name}", 'prop:Name', 0);
            AvisTree::addChild($this->hwndTree, $hIdentity, "Caption: {$caption}", 'prop:Caption', 0);
            AvisTree::expand($this->hwndTree, $hIdentity, 1);
        }

        // Layout Group
        $hLayout = AvisTree::addChild($this->hwndTree, $hRoot, 'Layout', 'group:Layout', 1);
        if ($hLayout !== 0) {
            AvisTree::addChild($this->hwndTree, $hLayout, "Left: {$x}", 'prop:Left', 0);
            AvisTree::addChild($this->hwndTree, $hLayout, "Top: {$y}", 'prop:Top', 0);
            AvisTree::addChild($this->hwndTree, $hLayout, "Width: {$w}", 'prop:Width', 0);
            AvisTree::addChild($this->hwndTree, $hLayout, "Height: {$h}", 'prop:Height', 0);
            AvisTree::expand($this->hwndTree, $hLayout, 1);
        }

        // Events Group
        $hEvents = AvisTree::addChild($this->hwndTree, $hRoot, 'Events', 'group:Events', 1);
        if ($hEvents !== 0) {
            $evtName = (strcasecmp($vbType, 'CommandButton') === 0 || strcasecmp($vbType, 'BUTTON') === 0)
                ? "{$name}_Click()"
                : "{$name}_Change()";
            AvisTree::addChild($this->hwndTree, $hEvents, "Handler: {$evtName}", 'event:' . $evtName, 0);
            AvisTree::expand($this->hwndTree, $hEvents, 1);
        }

        AvisTree::expand($this->hwndTree, $hRoot, 1);
        $this->syncEditValue($selected, $hwndPropVal);
    }

    /**
     * @param array<string, mixed>|null $selected
     */
    public function syncEditValue(?array $selected, int $hwndPropVal): void
    {
        if ($selected === null || $hwndPropVal === 0) {
            return;
        }
        $val = match ($this->activeProp) {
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
