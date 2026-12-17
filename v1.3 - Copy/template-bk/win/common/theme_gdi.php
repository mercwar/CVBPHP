<?php
class AvisThemeGdi {
    public FFI $cbord;

    public function __construct(?FFI $cbord = null) {
        if ($cbord !== null) {
            $this->cbord = $cbord;
        } else {
            $dll = file_exists('.\cbord.dll') ? '.\cbord.dll' : 'cbord.dll';
            $this->cbord = FFI::cdef("
                int      CbordGetConst(const char* name, intptr_t* outVal);
                intptr_t CbordExec(const char* expr);
            ", $dll);
        }

        $this->cbord->CbordExec('LoadLibraryA("dwmapi.dll")');
    }

    public function setDwmInt(int|FFI\CData $pHwnd, int $attr, int $val): void {
        static $dwm = null;
        if ($dwm === null) {
            $dwm = FFI::cdef("long DwmSetWindowAttribute(intptr_t hwnd, uint32_t dwAttribute, const void* pvAttribute, uint32_t cbAttribute);", "dwmapi.dll");
        }
        $hwnd       = is_int($pHwnd) ? $pHwnd : (int)$this->cbord->cast("intptr_t", $pHwnd)->cdata;
        $buf        = $dwm->new("uint32_t");
        $buf->cdata = $val;
        $dwm->DwmSetWindowAttribute($hwnd, $attr, FFI::addr($buf), 4);
    }

    public function fillRect(int|FFI\CData $hdc, int $l, int $t, int $r, int $b, int|FFI\CData $hBrush): void {
        $dc     = is_int($hdc) ? $hdc : (int)$this->cbord->cast("intptr_t", $hdc)->cdata;
        $br     = is_int($hBrush) ? $hBrush : (int)$this->cbord->cast("intptr_t", $hBrush)->cdata;
        $rc     = $this->cbord->new("int32_t[4]");
        $rc[0]  = $l;
        $rc[1]  = $t;
        $rc[2]  = $r;
        $rc[3]  = $b;
        $rcPtr  = (int)$this->cbord->cast("intptr_t", FFI::addr($rc))->cdata;
        $this->cbord->CbordExec("FillRect($dc, $rcPtr, $br)");
    }

    public function frameRect(int|FFI\CData $hdc, int $l, int $t, int $r, int $b, int|FFI\CData $hBrush): void {
        $dc     = is_int($hdc) ? $hdc : (int)$this->cbord->cast("intptr_t", $hdc)->cdata;
        $br     = is_int($hBrush) ? $hBrush : (int)$this->cbord->cast("intptr_t", $hBrush)->cdata;
        $rc     = $this->cbord->new("int32_t[4]");
        $rc[0]  = $l;
        $rc[1]  = $t;
        $rc[2]  = $r;
        $rc[3]  = $b;
        $rcPtr  = (int)$this->cbord->cast("intptr_t", FFI::addr($rc))->cdata;
        $this->cbord->CbordExec("FrameRect($dc, $rcPtr, $br)");
    }

    public function drawText(int|FFI\CData $hdc, string $text, int $l, int $t, int $r, int $b, int $fmt): void {
        $dc     = is_int($hdc) ? $hdc : (int)$this->cbord->cast("intptr_t", $hdc)->cdata;
        $rc     = $this->cbord->new("int32_t[4]");
        $rc[0]  = $l;
        $rc[1]  = $t;
        $rc[2]  = $r;
        $rc[3]  = $b;
        $rcPtr  = (int)$this->cbord->cast("intptr_t", FFI::addr($rc))->cdata;

        $len    = strlen($text) + 1;
        $txtBuf = $this->cbord->new("char[$len]");
        FFI::memcpy($txtBuf, $text . "\0", $len);
        $txtPtr = (int)$this->cbord->cast("intptr_t", FFI::addr($txtBuf))->cdata;

        $this->cbord->CbordExec("DrawTextA($dc, $txtPtr, -1, $rcPtr, $fmt)");
    }

    public function blitBox(
        int|FFI\CData $dstHdc,
        int $x,
        int $y,
        int $w,
        int $h,
        int|FFI\CData $fillBrush,
        int|FFI\CData $borderBrush,
        int $textColor,
        string $text,
        int $fmt,
        int|FFI\CData|null $hFont = null
    ): void {
        if ($w <= 0 || $h <= 0) return;

        $dc     = is_int($dstHdc) ? $dstHdc : (int)$this->cbord->cast("intptr_t", $dstHdc)->cdata;
        $memDc  = (int)$this->cbord->CbordExec("CreateCompatibleDC($dc)");
        $memBmp = (int)$this->cbord->CbordExec("CreateCompatibleBitmap($dc, $w, $h)");
        if ($memDc === 0 || $memBmp === 0) {
            if ($memDc !== 0) $this->cbord->CbordExec("DeleteDC($memDc)");
            return;
        }

        $oldBmp = (int)$this->cbord->CbordExec("SelectObject($memDc, $memBmp)");

        $this->fillRect($memDc, 0, 0, $w, $h, $fillBrush);
        $this->frameRect($memDc, 0, 0, $w, $h, $borderBrush);

        $this->cbord->CbordExec("SetBkMode($memDc, 1)");
        if ($hFont !== null) {
            $font = is_int($hFont) ? $hFont : (int)$this->cbord->cast("intptr_t", $hFont)->cdata;
            if ($font !== 0) {
                $this->cbord->CbordExec("SelectObject($memDc, $font)");
            }
        }
        $this->cbord->CbordExec("SetTextColor($memDc, $textColor)");
        $this->drawText($memDc, $text, 0, 0, $w, $h, $fmt);

        $this->cbord->CbordExec("BitBlt($dc, $x, $y, $w, $h, $memDc, 0, 0, 0x00CC0020)");

        $this->cbord->CbordExec("SelectObject($memDc, $oldBmp)");
        $this->cbord->CbordExec("DeleteObject($memBmp)");
        $this->cbord->CbordExec("DeleteDC($memDc)");
    }
}
