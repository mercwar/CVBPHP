<?php
class AvisFormContext {
    public AvisWindowRunner $win;
    public AvisControlsRunner $ctrls;
    public array $vars = [];
    private array $dllCache = [];

    public function __construct(AvisWindowRunner $win, AvisControlsRunner $ctrls) {
        $this->win   = $win;
        $this->ctrls = $ctrls;
    }

    // Read text from any designed control by Name or ID
    public function getText(string|int $ctrl): string {
        $h = $this->ctrls->get($ctrl);
        if ($h <= 0) return '';
        $buf = $this->win->ffi->new("char[4096]");
        $ptr = (int)$this->win->ffi->cast("intptr_t", FFI::addr($buf))->cdata;
        $this->win->ffi->CbordExec("GetWindowTextA($h, $ptr, 4096)");
        return FFI::string($buf);
    }

    // Write text to any designed control by Name or ID
    public function setText(string|int $ctrl, string $text): void {
        $h = $this->ctrls->get($ctrl);
        if ($h <= 0) return;
        $len = strlen($text) + 1;
        $buf = $this->win->ffi->new("char[$len]");
        FFI::memcpy($buf, $text . "\0", $len);
        $ptr = (int)$this->win->ffi->cast("intptr_t", FFI::addr($buf))->cdata;
        $this->win->ffi->CbordExec("SendMessageA($h, 0x000C, 0, $ptr)"); // WM_SETTEXT
    }

    // Execute any Win32 API expression through cbord.dll
    public function exec(string $win32Expr): int {
        return (int)$this->win->ffi->CbordExec($win32Expr);
    }

    // Call any function in your compiled C DLLs (avis_box.dll, avis_fio.dll, avis_json.dll, etc.)
    public function callDll(string $dllName, string $cProto, string $funcName, array $args = []): mixed {
        $extDir = realpath(__DIR__ . '\..\..\..\ext') ?: '';
        $path   = ($extDir !== '' && strpos($dllName, '\\') === false && file_exists($extDir . '\\' . $dllName))
            ? ($extDir . '\\' . $dllName)
            : $dllName;

        $key = $path . '|' . $cProto;
        if (!isset($this->dllCache[$key])) {
            $this->dllCache[$key] = FFI::cdef($cProto, $path);
        }
        return $this->dllCache[$key]->$funcName(...$args);
    }
}
class AvisEventsRunner {
    private AvisFormContext $ctx;
    private array $controlsSpec = [];
    private array $eventMap = [];
    private array $btnStates = [];
    private array $textCache = [];
    private array $comboCache = [];
    private array $dropCache = [];
    private array $scrollCache = [];
    private array $progCache = [];
    private array $mouseDownCache = [];
    private array $lastClickTime = [];
    private array $keyStates = [];
    private int $lastFocusHwnd = 0;
    private int $lastW = 0;
    private int $lastH = 0;

    public function __construct(AvisWindowRunner $win, AvisControlsRunner $ctrls) {
        $this->ctx = new AvisFormContext($win, $ctrls);
    }

    public function loadCodeBehind(string $codeFile, array $controlsSpec, array $eventMap): void {
        $this->controlsSpec = $controlsSpec;
        $this->eventMap     = $eventMap;

        if ($codeFile !== '' && file_exists($codeFile)) {
            require_once $codeFile;
        }

        foreach ($this->controlsSpec as $c) {
            $name = $c['name'] ?? '';
            if ($name === '') continue;
            $this->textCache[$name]   = $this->ctx->getText($name);
            $this->comboCache[$name]  = -1;
            $this->dropCache[$name]   = false;
            $this->scrollCache[$name] = 0;
            $this->progCache[$name]   = 0;
        }

        $this->invoke('Form_Load');
        $this->checkResize();
        $this->invoke('Form_Paint');
    }

    public function pollEvents(): void {
        $ffi = $this->ctx->win->ffi;
        $this->checkResize();
        $this->checkKeys();

        $curFocus = (int)$ffi->CbordExec('GetFocus()');
        $lmbDown  = (((int)$ffi->CbordExec('GetAsyncKeyState(1)') & 0x8000) !== 0);

        $pt    = $ffi->new('int32_t[2]');
        $ptPtr = (int)$ffi->cast('intptr_t', FFI::addr($pt))->cdata;
        $ffi->CbordExec("GetCursorPos($ptPtr)");
        $mx = (int)$pt[0];
        $my = (int)$pt[1];

        foreach ($this->controlsSpec as $c) {
            $name = $c['name'] ?? '';
            $cls  = strtoupper($c['class'] ?? '');
            $h    = $this->ctx->ctrls->get($name);
            if ($name === '' || $h <= 0) continue;

            // Focus events (GotFocus / LostFocus)
            if ($curFocus !== $this->lastFocusHwnd) {
                if ($this->lastFocusHwnd === $h) {
                    $this->invoke("{$name}_LostFocus");
                }
                if ($curFocus === $h) {
                    $this->invoke("{$name}_GotFocus");
                }
            }

            // Mouse hit-test for MouseDown / MouseUp / Click / DblClick
            $rc    = $ffi->new('int32_t[4]');
            $rcPtr = (int)$ffi->cast('intptr_t', FFI::addr($rc))->cdata;
            $ffi->CbordExec("GetWindowRect($h, $rcPtr)");
            $inside  = ($mx >= $rc[0] && $mx <= $rc[2] && $my >= $rc[1] && $my <= $rc[3]);
            $wasDown = $this->mouseDownCache[$name] ?? false;

            if ($lmbDown && !$wasDown && $inside) {
                $this->mouseDownCache[$name] = true;
                $this->invoke("{$name}_MouseDown");
            } elseif (!$lmbDown && $wasDown) {
                $this->mouseDownCache[$name] = false;
                if ($inside) {
                    $this->invoke("{$name}_MouseUp");
                    if ($cls !== 'BUTTON') {
                        $this->invoke("{$name}_Click");
                    }
                    $now = microtime(true);
                    if (($now - ($this->lastClickTime[$name] ?? 0.0)) <= 0.45) {
                        $this->invoke("{$name}_DblClick");
                        $this->lastClickTime[$name] = 0.0;
                    } else {
                        $this->lastClickTime[$name] = $now;
                    }
                }
            }

            // Control-specific events
            if ($cls === 'BUTTON') {
                $state  = (int)$ffi->CbordExec("SendMessageA($h, 0x00F2, 0, 0)");
                $isDown = (($state & 0x0004) !== 0);
                $prev   = $this->btnStates[$name] ?? false;
                $this->btnStates[$name] = $isDown;

                if ($prev && !$isDown) {
                    $this->invoke("{$name}_Click");
                    $this->invoke("{$name}_Change");
                }
            } elseif ($cls === 'EDIT') {
                $cur = $this->ctx->getText($name);
                if ($cur !== ($this->textCache[$name] ?? '')) {
                    $this->textCache[$name] = $cur;
                    $this->invoke("{$name}_Change");
                }
            } elseif ($cls === 'COMBOBOX') {
                $sel = (int)$ffi->CbordExec("SendMessageA($h, 0x0147, 0, 0)");
                if ($sel !== ($this->comboCache[$name] ?? -1)) {
                    $this->comboCache[$name] = $sel;
                    $this->invoke("{$name}_Change");
                }
                $dropped = ((int)$ffi->CbordExec("SendMessageA($h, 0x0157, 0, 0)") !== 0);
                if ($dropped && !($this->dropCache[$name] ?? false)) {
                    $this->invoke("{$name}_DropDown");
                }
                $this->dropCache[$name] = $dropped;
            } elseif ($cls === 'LISTBOX') {
                $sel = (int)$ffi->CbordExec("SendMessageA($h, 0x0188, 0, 0)");
                if ($sel !== ($this->comboCache[$name] ?? -1)) {
                    $this->comboCache[$name] = $sel;
                    $this->invoke("{$name}_Change");
                }
                $topIdx = (int)$ffi->CbordExec("SendMessageA($h, 0x018E, 0, 0)");
                if ($topIdx !== ($this->scrollCache[$name] ?? 0)) {
                    $this->scrollCache[$name] = $topIdx;
                    $this->invoke("{$name}_Scroll");
                }
            } elseif ($cls === 'MSCTLS_PROGRESS32') {
                $pos = (int)$ffi->CbordExec("SendMessageA($h, 0x0408, 0, 0)");
                if ($pos !== ($this->progCache[$name] ?? 0)) {
                    $this->progCache[$name] = $pos;
                    $this->invoke("{$name}_Change");
                }
            }
        }

        $this->lastFocusHwnd = $curFocus;
        $this->invoke('Form_Tick');
    }

    public function unload(): void {
        $this->invoke('Form_Unload');
    }

    private function checkResize(): void {
        $hwnd = $this->ctx->win->hwnd;
        if ($hwnd <= 0) return;

        $rc    = $this->ctx->win->ffi->new('uint8_t[16]');
        $rcPtr = (int)$this->ctx->win->ffi->cast('intptr_t', FFI::addr($rc))->cdata;
        $this->ctx->win->ffi->CbordExec("GetClientRect($hwnd, $rcPtr)");

        $w = (int)$this->ctx->win->ffi->cast('int32_t*', FFI::addr($rc[8]))[0];
        $h = (int)$this->ctx->win->ffi->cast('int32_t*', FFI::addr($rc[12]))[0];
        if ($w > 0 && $h > 0 && ($w !== $this->lastW || $h !== $this->lastH)) {
            $this->lastW = $w;
            $this->lastH = $h;
            $this->ctx->vars['clientWidth']  = $w;
            $this->ctx->vars['clientHeight'] = $h;
            $this->invoke('Form_Resize');
            $this->invoke('Form_Paint');
        }
    }

    private function checkKeys(): void {
        $hwnd = $this->ctx->win->hwnd;
        if ($hwnd <= 0) return;
        $fg = (int)$this->ctx->win->ffi->CbordExec('GetForegroundWindow()');
        if ($fg !== $hwnd && (int)$this->ctx->win->ffi->CbordExec("IsChild($hwnd, $fg)") === 0) return;

        $focusHwnd = (int)$this->ctx->win->ffi->CbordExec('GetFocus()');
        $focusedCtrlName = '';
        foreach ($this->controlsSpec as $c) {
            $name = $c['name'] ?? '';
            if ($name !== '' && $this->ctx->ctrls->get($name) === $focusHwnd) {
                $focusedCtrlName = $name;
                break;
            }
        }

        for ($vk = 8; $vk <= 222; $vk++) {
            $down = (((int)$this->ctx->win->ffi->CbordExec("GetAsyncKeyState($vk)") & 0x8000) !== 0);
            $was  = $this->keyStates[$vk] ?? false;
            $this->keyStates[$vk] = $down;
            if ($down && !$was) {
                $this->ctx->vars['keyCode'] = $vk;
                $this->invoke('Form_KeyDown');
                if ($focusedCtrlName !== '') {
                    $this->invoke("{$focusedCtrlName}_KeyDown");
                }
            }
        }
    }

    private function invoke(string $eventName): void {
        $fn = $this->eventMap[$eventName] ?? $eventName;
        if ($fn !== '' && function_exists($fn)) {
            $fn($this->ctx);
        }
    }
}