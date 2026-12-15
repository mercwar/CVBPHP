<?php
require_once __DIR__ . '/theme_gdi.php';

class AvisThemeRunner {
    private AvisWindowRunner $win;
    private AvisThemeGdi $gdi;
    private int $hwnd = 0;
    private array $ctrls = [];

    private ?FFI\CData $pt = null;
    private ?FFI\CData $rcWin = null;
    private ?FFI\CData $cBuf = null;
    private int $ptAddr = 0;
    private int $rcWinAddr = 0;
    private int $cBufAddr = 0;

    private int $hFont = 0;
    private int $brObsidian = 0;
    private int $brCard = 0;
    private int $brHover = 0;
    private int $brGold = 0;
    private int $brRuby = 0;
    private int $brLightGray = 0;

    private string $lastStatusText = '';
    private string $lastBtnSig = '';
    private string $lastWinRect = '';
    private int $tickCounter = 0;

    public function __construct(AvisWindowRunner $win) {
        $this->win = $win;
        $this->gdi = new AvisThemeGdi();

        $cb = $this->gdi->cbord;
        $this->pt    = $cb->new("int32_t[2]");
        $this->rcWin = $cb->new("int32_t[4]");
        $this->cBuf  = $cb->new("char[512]");

        $this->ptAddr    = (int)$cb->cast("intptr_t", FFI::addr($this->pt))->cdata;
        $this->rcWinAddr = (int)$cb->cast("intptr_t", FFI::addr($this->rcWin))->cdata;
        $this->cBufAddr  = (int)$cb->cast("intptr_t", FFI::addr($this->cBuf))->cdata;
    }

    private function exec(string $expr): int {
        return (int)$this->gdi->cbord->CbordExec($expr);
    }

    public function applyBlackglassGold(int $hwnd, array $controlsSpec = [], array $handles = []): void {
        if ($hwnd <= 0) return;

        $this->hwnd = $hwnd;
        $this->ctrls = [];

        // Enable WS_CLIPCHILDREN (0x02000000) so parent repaints never wipe/flash child buttons
        $winStyle = $this->exec("GetWindowLongPtrA({$this->hwnd}, -16)");
        $this->exec("SetWindowLongPtrA({$this->hwnd}, -16, " . ($winStyle | 0x02000000) . ")");

        foreach ($controlsSpec as $c) {
            $name = $c['name'] ?? '';
            $h    = (int)($handles[$name] ?? 0);
            if ($name !== '' && $h > 0) {
                $this->ctrls[] = [
                    'name'  => $name,
                    'hwnd'  => $h,
                    'class' => strtoupper($c['class'] ?? ''),
                    'text'  => (string)($c['text'] ?? ''),
                    'style' => $c['style'] ?? [],
                    'x'     => (int)($c['x'] ?? 0),
                    'y'     => (int)($c['y'] ?? 0),
                    'w'     => (int)($c['width'] ?? 100),
                    'h'     => (int)($c['height'] ?? 24),
                ];
            }
        }

        // 1. DWM Obsidian Blackglass Titlebar + 24K Gold Border + Fire Gem Gold Title Text
        $this->gdi->setDwmInt($this->hwnd, 20, 1);          // DWMWA_USE_IMMERSIVE_DARK_MODE
        $this->gdi->setDwmInt($this->hwnd, 35, 0x00140E10); // Obsidian Blackglass Caption (#100E14)
        $this->gdi->setDwmInt($this->hwnd, 34, 0x001AD7FF); // 24K Gold Border (#FFD71A)
        $this->gdi->setDwmInt($this->hwnd, 36, 0x004CE6FF); // Fire Gem Gold Caption Text (#FFE64C)
        $this->exec("DwmFlush()");

        // 2. Create 64-bit GDI Brushes & Font + Set Base Obsidian Window Brush
        $this->brObsidian  = $this->exec("CreateSolidBrush(0x00181114)"); // Deep Obsidian (#141118)
        $this->brCard      = $this->exec("CreateSolidBrush(0x00261D22)"); // Smoked Blackglass (#221D26)
        $this->brHover     = $this->exec("CreateSolidBrush(0x00382832)"); // Warm Smoked Hover (#322838)
        $this->brGold      = $this->exec("CreateSolidBrush(0x001AD7FF)"); // 24K Gold (#FFD71A)
        $this->brRuby      = $this->exec("CreateSolidBrush(0x002818B8)"); // Fire Gem Ruby (#B81828)
        $this->brLightGray = $this->exec("CreateSolidBrush(0x00EAE4E2)"); // Light Gray (#E2E4EA)
        $this->hFont       = $this->exec("GetStockObject(17)");           // DEFAULT_GUI_FONT

        if ($this->brObsidian !== 0) {
            $this->exec("SetClassLongPtrA({$this->hwnd}, -10, {$this->brObsidian})"); // GCLP_HBRBACKGROUND
        }

        // 3. Hide raw gray STATIC labels & switch push buttons to BS_OWNERDRAW (0x0B)
        foreach ($this->ctrls as $c) {
            $cls     = $c['class'];
            $ch      = $c['hwnd'];
            $isGroup = ($cls === 'BUTTON' && in_array(7, $c['style'], true));

            if (($cls === 'STATIC' && $c['name'] !== 'formCanvas') || $isGroup) {
                $this->exec("ShowWindow($ch, 0)");
            } elseif ($cls === 'BUTTON') {
                $curStyle = $this->exec("GetWindowLongPtrA($ch, -16)");
                $newStyle = ($curStyle & ~0x0F) | 0x0B; // BS_OWNERDRAW
                $this->exec("SetWindowLongPtrA($ch, -16, $newStyle)");
            }
        }

        $this->exec("SetWindowPos({$this->hwnd}, 0, 0, 0, 0, 0, 0x0027)");
        $this->exec("InvalidateRect({$this->hwnd}, 0, 0)");
        $this->paintOverlay(true);
    }

    public function paintOverlay(bool $force = false): void {
        if ($this->hwnd <= 0 || $this->brObsidian === 0 || $this->pt === null || $this->rcWin === null) return;

        $this->exec("GetCursorPos({$this->ptAddr})");
        $this->exec("ScreenToClient({$this->hwnd}, {$this->ptAddr})");
        $mx    = (int)$this->pt[0];
        $my    = (int)$this->pt[1];
        $lDown = (($this->exec("GetKeyState(1)") & 0x8000) !== 0);

        $this->exec("GetClientRect({$this->hwnd}, {$this->rcWinAddr})");
        $winSig = "{$this->rcWin[2]}x{$this->rcWin[3]}";

        $this->tickCounter++;
        $periodic = ($this->tickCounter <= 3) || ($this->tickCounter % 45 === 0);
        $moved    = false;

        if ($force || $periodic || $winSig !== $this->lastWinRect) {
            $rcCtrl    = $this->gdi->cbord->new("int32_t[4]");
            $rcCtrlPtr = (int)$this->gdi->cbord->cast("intptr_t", FFI::addr($rcCtrl))->cdata;
            foreach ($this->ctrls as $idx => $c) {
                if ($c['hwnd'] > 0 && $this->exec("IsWindow({$c['hwnd']})") > 0) {
                    $this->exec("GetWindowRect({$c['hwnd']}, {$rcCtrlPtr})");
                    $this->exec("MapWindowPoints(0, {$this->hwnd}, {$rcCtrlPtr}, 2)");
                    $nx = (int)$rcCtrl[0];
                    $ny = (int)$rcCtrl[1];
                    $nw = (int)($rcCtrl[2] - $rcCtrl[0]);
                    $nh = (int)($rcCtrl[3] - $rcCtrl[1]);
                    if ($nx !== $c['x'] || $ny !== $c['y'] || $nw !== $c['w'] || $nh !== $c['h']) {
                        $this->ctrls[$idx]['x'] = $nx;
                        $this->ctrls[$idx]['y'] = $ny;
                        $this->ctrls[$idx]['w'] = $nw;
                        $this->ctrls[$idx]['h'] = $nh;
                        $moved = true;
                    }
                }
            }
            if ($moved) {
                $this->exec("InvalidateRect({$this->hwnd}, 0, 0)");
            }
        }

        $btnStates = [];
        $btnSig    = '';
        $statusTxt = '';

        foreach ($this->ctrls as $c) {
            $name = $c['name'];
            if ($name === 'statusLabel') {
                FFI::memset($this->cBuf, 0, 512);
                $this->exec("GetWindowTextA({$c['hwnd']}, {$this->cBufAddr}, 512)");
                $statusTxt = FFI::string($this->cBuf);
            } elseif ($c['class'] === 'BUTTON' && !in_array(7, $c['style'], true)) {
                $hover  = ($mx >= $c['x'] && $mx <= ($c['x'] + $c['w']) && $my >= $c['y'] && $my <= ($c['y'] + $c['h']));
                $pushed = ($hover && $lDown);
                $stCode = $pushed ? 2 : ($hover ? 1 : 0);
                $btnStates[$name] = $stCode;
                $btnSig .= $stCode;
            }
        }

        $chromeDirty = $force || $moved || $periodic || ($winSig !== $this->lastWinRect);
        $statusDirty = $chromeDirty || ($statusTxt !== $this->lastStatusText);
        $btnsDirty   = $chromeDirty || ($btnSig !== $this->lastBtnSig);

        if (!$chromeDirty && !$statusDirty && !$btnsDirty) {
            return;
        }

        $this->lastWinRect    = $winSig;
        $this->lastStatusText = $statusTxt;
        $this->lastBtnSig     = $btnSig;

        $hdc = $this->exec("GetDC({$this->hwnd})");
        if ($hdc === 0) return;

        $this->exec("SetBkMode($hdc, 1)");
        if ($this->hFont !== 0) {
            $this->exec("SelectObject($hdc, {$this->hFont})");
        }

        if ($chromeDirty) {
            $winW = max(1020, (int)$this->rcWin[2]);
            $this->gdi->fillRect($hdc, 0, 0, $winW, 2, $this->brRuby);
            $this->gdi->fillRect($hdc, 0, 2, $winW, 4, $this->brGold);

            foreach ($this->ctrls as $c) {
                $cls     = $c['class'];
                $name    = $c['name'];
                $x       = $c['x'];
                $y       = $c['y'];
                $w       = $c['w'];
                $h       = $c['h'];
                $isGroup = ($cls === 'BUTTON' && in_array(7, $c['style'], true));

                if ($cls === 'STATIC' && $name !== 'formCanvas' && $name !== 'statusLabel') {
                    $this->gdi->fillRect($hdc, $x, $y, $x + $w, $y + $h, $this->brObsidian);
                    $this->exec("SetTextColor($hdc, 0x001AD7FF)");
                    $this->gdi->drawText($hdc, $c['text'], $x, $y, $x + $w, $y + $h, 0x24);
                } elseif ($isGroup) {
                    $this->gdi->frameRect($hdc, $x, $y + 7, $x + $w, $y + $h, $this->brGold);
                    $badgeW = max(72, strlen($c['text']) * 8 + 10);
                    $this->gdi->fillRect($hdc, $x + 10, $y, $x + 10 + $badgeW, $y + 16, $this->brObsidian);
                    $this->exec("SetTextColor($hdc, 0x001AD7FF)");
                    $this->gdi->drawText($hdc, $c['text'], $x + 12, $y, $x + 10 + $badgeW, $y + 16, 0x24);
                } elseif ($cls === 'EDIT') {
                    $this->gdi->frameRect($hdc, $x - 1, $y - 1, $x + $w + 1, $y + $h + 1, $this->brGold);
$eHdc = $this->exec("GetDC({$c['hwnd']})");
if ($eHdc !== 0) {
$this->gdi->frameRect($eHdc, 0, 0, $w, $h, $this->brLightGray);
$this->exec("ReleaseDC({$c['hwnd']}, $eHdc)");
}
}
}
}
if ($statusDirty) {
foreach ($this->ctrls as $c) {
if ($c['name'] === 'statusLabel') {
$this->gdi->blitBox(
$hdc, $c['x'], $c['y'], $c['w'], $c['h'],
$this->brCard, $this->brGold, 0x004CE6FF,
"  " . $statusTxt, 0x24, $this->hFont
);
break;
}
}
}
if ($btnsDirty) {
foreach ($this->ctrls as $c) {
if ($c['class'] === 'BUTTON' && !in_array(7, $c['style'], true)) {
$bHdc = $this->exec("GetDC({$c['hwnd']})");
if ($bHdc !== 0) {
$stCode = $btnStates[$c['name']] ?? 0;
$fill   = ($stCode === 2) ? $this->brRuby : (($stCode === 1) ? $this->brHover : $this->brCard);
$border = ($stCode > 0)   ? $this->brGold : $this->brLightGray;
$txtClr = ($stCode === 2) ? 0x00FFFFFF    : (($stCode === 1) ? 0x001AD7FF : 0x004CE6FF);
$this->gdi->blitBox(
$bHdc, 0, 0, $c['w'], $c['h'],
$fill, $border, $txtClr,
$c['text'], 0x25, $this->hFont
);
$this->exec("ReleaseDC({$c['hwnd']}, $bHdc)");
}
}
}
}
$this->exec("ReleaseDC({$this->hwnd}, $hdc)");
}
}