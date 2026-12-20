<?php
declare(strict_types=1);

require_once __DIR__ . '\\CvbContextMenu.php';
require_once __DIR__ . '\\CvbWin32TreeView.php';
require_once __DIR__ . '\\CvbPropertyTreeBuilder.php';

/**
 * CVBPHP v1.4 — Authentic VB6 Property Inspector Dock Coordinator
 * Location: programs\ide\CvbPropertyTreeDock.php
 */
final class CvbPropertyTreeDock
{
    public const TREE_PROPERTIES     = 402;

    // Authentic VB6 Properties Window Context Menu Command IDs
    public const CTX_VB6_DESCRIPTION = 4601;
    public const CTX_VB6_CATEGORIZED = 4602;
    public const CTX_VB6_ALPHABETIC  = 4603;
    public const CTX_VB6_DOCKABLE    = 4604;
    public const CTX_VB6_HIDE        = 4605;

    public int $hwndTree        = 0;
    public int $hwndDescription = 0;

    private CvbWin32TreeView $tree;
    private CvbPropertyTreeBuilder $builder;

    private string $activeProp  = 'Caption';
    private bool $isCategorized = true;
    private bool $showDesc      = true;
    private bool $isDockable    = true;
    private bool $isHidden      = false;

    public function __construct()
    {
        $this->tree    = new CvbWin32TreeView();
        $this->builder = new CvbPropertyTreeBuilder();
    }

    public function create(int $hwndFrame, int $x, int $y, int $w, int $h): int
    {
        $descH = $this->showDesc ? 42 : 0;
        $treeH = max(60, $h - $descH - ($this->showDesc ? 4 : 0));

        $this->hwndTree = $this->tree->create($hwndFrame, self::TREE_PROPERTIES, $x, $y, $w, $treeH);
        AvisTracker::bind('TREE_PROPERTIES', $this->hwndTree);

        $this->hwndDescription = AvisWinCtrl::createControl(
            $hwndFrame,
            'STATIC',
            0,
            $this->builder->getDescription($this->activeProp),
            $x,
            $y + $treeH + 4,
            $w,
            42,
            0x00800000 | 0x04000000
        );

        return $this->hwndTree;
    }

    public function resize(int $x, int $y, int $w, int $h): void
    {
        if ($this->hwndTree === 0) {
            return;
        }

        if ($this->isHidden) {
            $this->tree->show(0);
            if ($this->hwndDescription !== 0) {
                AvisWinCtrl::show($this->hwndDescription, 0);
            }
            return;
        }

        $this->tree->show(5);

        if ($this->showDesc && $this->hwndDescription !== 0) {
            $descH = 42;
            $treeH = max(60, $h - $descH - 4);
            $this->tree->setBounds($x, $y, $w, $treeH);
            AvisWinCtrl::show($this->hwndDescription, 5);
            AvisWinCtrl::setBounds($this->hwndDescription, $x, $y + $treeH + 4, $w, $descH);
        } else {
            $this->tree->setBounds($x, $y, $w, $h);
            if ($this->hwndDescription !== 0) {
                AvisWinCtrl::show($this->hwndDescription, 0);
            }
        }
    }

    public function getSelectedTag(): string
    {
        return $this->tree->getSelectedTag();
    }

    public function getSelectedPropertyName(): string
    {
        $tag = $this->getSelectedTag();
        if (str_starts_with($tag, 'prop:')) {
            $this->activeProp = substr($tag, 5);
        }
        return $this->activeProp;
    }

    public function isCategorized(): bool
    {
        return $this->isCategorized;
    }

    public function setCategorized(bool $categorized): void
    {
        $this->isCategorized = $categorized;
    }

    public function toggleDescription(): void
    {
        $this->showDesc = !$this->showDesc;
    }

    public function toggleDockable(): void
    {
        $this->isDockable = !$this->isDockable;
    }

    public function setHidden(bool $hidden): void
    {
        $this->isHidden = $hidden;
    }

    public function showContextMenu(int $hwndOwner): int
    {
        $this->tree->selectItemAtCursor();

        $menu = CvbContextMenu::create()
            ->addItem(self::CTX_VB6_DESCRIPTION, 'Description', true, $this->showDesc)
            ->addSeparator()
            ->addItem(self::CTX_VB6_CATEGORIZED, 'Categorized', true, $this->isCategorized)
            ->addItem(self::CTX_VB6_ALPHABETIC, 'Alphabetic', true, !$this->isCategorized)
            ->addSeparator()
            ->addItem(self::CTX_VB6_DOCKABLE, 'Dockable', true, $this->isDockable)
            ->addItem(self::CTX_VB6_HIDE, 'Hide');

        return $menu->showAtCursor($hwndOwner);
    }

    /**
     * @param array<string, mixed>|null $selected
     */
    public function syncFromSelection(?array $selected, int $hwndPropVal): bool
    {
        $tag = $this->getSelectedTag();
        if (!str_starts_with($tag, 'prop:')) {
            return false;
        }
        $this->activeProp = substr($tag, 5);
        $this->updateDescriptionText();
        $this->builder->syncEditBox($selected, $this->activeProp, $hwndPropVal);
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
        $this->builder->populate($this->tree, $selected, $this->isCategorized, $this->activeProp);
        $this->updateDescriptionText();
        $this->builder->syncEditBox($selected, $this->activeProp, $hwndPropVal);
    }

    /**
     * @param array<string, mixed>|null $selected
     */
    public function syncEditValue(?array $selected, int $hwndPropVal): void
    {
        $this->builder->syncEditBox($selected, $this->activeProp, $hwndPropVal);
    }

    private function updateDescriptionText(): void
    {
        if ($this->hwndDescription !== 0) {
            AvisWinCtrl::setText($this->hwndDescription, $this->builder->getDescription($this->activeProp));
        }
    }
}
