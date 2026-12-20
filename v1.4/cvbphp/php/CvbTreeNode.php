<?php
declare(strict_types=1);

class CvbTreeNode
{
    public const KIND_ROOT     = 'root';
    public const KIND_FOLDER   = 'folder';
    public const KIND_PROJECT  = 'project';
    public const KIND_FILE     = 'file';
    public const KIND_CLASS    = 'class';
    public const KIND_FUNCTION = 'function';
    public const KIND_PROPERTY = 'property';
    public const KIND_TOOL     = 'tool';

    public string $id;
    public string $label;
    public string $kind;
    public string $filePath;
    public int $line;
    public int $hTreeItem = 0;
    public bool $expanded = false;

    /** @var array<string, mixed> */
    public array $meta = [];

    /** @var array<int, CvbTreeNode> */
    public array $children = [];

    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        string $id,
        string $label,
        string $kind = self::KIND_FILE,
        string $filePath = '',
        int $line = 0,
        array $meta = []
    ) {
        $this->id       = $id;
        $this->label    = $label;
        $this->kind     = $kind;
        $this->filePath = $filePath;
        $this->line     = $line;
        $this->meta     = $meta;
    }

    public function addChild(CvbTreeNode $child): CvbTreeNode
    {
        $this->children[] = $child;
        return $child;
    }
}
