<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Direct Win32 Popup Context Menu Builder
 * Location: programs\ide\CvbContextMenu.php
 */
final class CvbContextMenu
{
    private const MF_STRING    = 0x0000;
    private const MF_GRAYED    = 0x0001;
    private const MF_CHECKED   = 0x0008;
    private const MF_SEPARATOR = 0x0800;

    private const TPM_LEFTALIGN = 0x0000;
    private const TPM_RETURNCMD = 0x0100;

    /** @var array<int, array{type: string, id: int, label: string, flags: int}> */
    private array $items = array();

    public static function create(): self
    {
        return new self();
    }

    public function addItem(int $cmdId, string $label, bool $enabled = true, bool $checked = false): self
    {
        $flags = self::MF_STRING;
        if (!$enabled) {
            $flags |= self::MF_GRAYED;
        }
        if ($checked) {
            $flags |= self::MF_CHECKED;
        }

        $this->items[] = array(
            'type'  => 'item',
            'id'    => $cmdId,
            'label' => $label,
            'flags' => $flags,
        );
        return $this;
    }

    public function addSeparator(): self
    {
        $this->items[] = array(
            'type'  => 'sep',
            'id'    => 0,
            'label' => '',
            'flags' => self::MF_SEPARATOR,
        );
        return $this;
    }

    public function showAtCursor(int $hwndOwner, ?int $x = null, ?int $y = null): int
    {
        if ($hwndOwner === 0 || empty($this->items)) {
            return 0;
        }

        $hMenu = (int) AvisCore::call('user32.dll', 'CreatePopupMenu');
        if ($hMenu === 0) {
            return 0;
        }

        try {
            foreach ($this->items as $item) {
                AvisCore::call('user32.dll', 'AppendMenuA', $hMenu, $item['flags'], $item['id'], $item['label']);
            }

            if ($x === null || $y === null) {
                $pt = $this->getCursorPos();
                $x  = $pt['x'];
                $y  = $pt['y'];
            }

            AvisCore::call('user32.dll', 'ReleaseCapture');
            AvisCore::call('user32.dll', 'SetForegroundWindow', $hwndOwner);

            $flags = self::TPM_LEFTALIGN | self::TPM_RETURNCMD;
            return (int) AvisCore::call('user32.dll', 'TrackPopupMenu', $hMenu, $flags, $x, $y, 0, $hwndOwner, 0);
        } finally {
            AvisCore::call('user32.dll', 'DestroyMenu', $hMenu);
        }
    }

    /**
     * @return array{x: int, y: int}
     */
    private function getCursorPos(): array
    {
        $pPt = AvisCore::alloc(8);
        if ($pPt === 0) {
            return array('x' => 100, 'y' => 100);
        }
        try {
            AvisCore::call('user32.dll', 'GetCursorPos', $pPt);
            return array(
                'x' => (int) AvisCore::readI32($pPt, 0),
                'y' => (int) AvisCore::readI32($pPt, 4),
            );
        } finally {
            AvisCore::free($pPt);
        }
    }
}
