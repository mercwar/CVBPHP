<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — FireGem Studio Win32 Window & Chat Message Loop Class
 * Location: programs\examples\firegem\FireGemStudioWindow.php
 */
final class FireGemStudioWindow
{
    private const WS_OVERLAPPEDWINDOW = 0x00CF0000;
    private const WS_VISIBLE          = 0x10000000;
    private const WS_CLIPCHILDREN     = 0x02000000;

    private const WM_KEYDOWN          = 0x0100;
    private const WM_COMMAND          = 0x0111;
    private const WM_LBUTTONUP        = 0x0202;
    private const WM_CLOSE            = 0x0010;
    private const WM_DESTROY          = 0x0002;
    private const WM_FG_EVENT_TRIGGER = 0x0850;

    private const VK_RETURN           = 0x0D;
    private const DEFAULT_GUI_FONT    = 17;
    private const COLOR_BTNFACE       = 15;
    private const IDC_ARROW           = 32512;
    private const SW_SHOWNORMAL       = 1;

    private const OFN_FILEMUSTEXIST   = 0x00001000;
    private const OFN_PATHMUSTEXIST   = 0x00000800;
    private const OFN_NOCHANGEDIR     = 0x00000008;

    private FireGemStudio $controller;

    private int $hInstance        = 0;
    private int $hGuiFont         = 0;
    private int $hwndMain         = 0;
    private bool $wasLButtonDown  = false;

    /** @var array<int, int> */
    private array $controls = array();

    public function __construct(FireGemStudio $controller)
    {
        $this->controller = $controller;
    }

    public function getHwnd(): int
    {
        return $this->hwndMain;
    }

    public function getChatInputHwnd(): int
    {
        return $this->controls[FireGemStudioLayout::IDC_EDIT_INPUT] ?? 0;
    }

    public function triggerSend(): void
    {
        $this->dispatchCommand(FireGemStudioLayout::IDC_BTN_SEND);
    }

    public function isOpen(): bool
    {
        return $this->hwndMain !== 0 && (int) AvisWin32::IsWindow($this->hwndMain) !== 0;
    }

    public function focus(): void
    {
        if (!$this->isOpen()) {
            return;
        }
        AvisWin32::ShowWindow($this->hwndMain, 9);
        $hMdiClient = (int) ($GLOBALS['AVIS_MDICLIENT_HWND'] ?? 0);
        if ($hMdiClient !== 0) {
            AvisWin32::SendMessageA($hMdiClient, 0x0222, $this->hwndMain, 0);
        } else {
            AvisCore::call('user32.dll', 'SetForegroundWindow', $this->hwndMain);
        }
    }

    public function tick(): bool
    {
        if ($this->hwndMain === 0 || (int) AvisWin32::IsWindow($this->hwndMain) === 0) {
            $this->hwndMain = 0;
            return false;
        }

        $lState         = (int) AvisCore::call('user32.dll', 'GetAsyncKeyState', 0x01);
        $isLDown        = (($lState & 0x8000) !== 0);
        $lButtonRelease = (!$isLDown && $this->wasLButtonDown);
        $this->wasLButtonDown = $isLDown;

        if ($lButtonRelease) {
            $pPt   = AvisDll::alloc(8);
            $pRect = AvisDll::alloc(16);
            if ($pPt !== 0 && $pRect !== 0) {
                AvisCore::call('user32.dll', 'GetCursorPos', $pPt);
                $cx = AvisDll::readI32($pPt, 0);
                $cy = AvisDll::readI32($pPt, 4);

                foreach (array(
                    FireGemStudioLayout::IDC_BTN_BROWSE,
                    FireGemStudioLayout::IDC_BTN_PROBE,
                    FireGemStudioLayout::IDC_BTN_LOAD,
                    FireGemStudioLayout::IDC_BTN_UNLOAD,
                    FireGemStudioLayout::IDC_BTN_PROMPT,
                    FireGemStudioLayout::IDC_BTN_EVENT,
                    FireGemStudioLayout::IDC_BTN_SEND,
                ) as $btnId) {
                    $hBtn = $this->controls[$btnId] ?? 0;
                    if ($hBtn === 0) {
                        continue;
                    }
                    AvisCore::call('user32.dll', 'GetWindowRect', $hBtn, $pRect);
                    $l = AvisDll::readI32($pRect, 0);
                    $t = AvisDll::readI32($pRect, 4);
                    $r = AvisDll::readI32($pRect, 8);
                    $b = AvisDll::readI32($pRect, 12);
                    if ($cx >= $l && $cx <= $r && $cy >= $t && $cy <= $b) {
                        $this->dispatchCommand($btnId);
                        break;
                    }
                }
            }
            if ($pRect !== 0) {
                AvisDll::freeMem($pRect);
            }
            if ($pPt !== 0) {
                AvisDll::freeMem($pPt);
            }
        }

        return true;
    }

    public function create(): bool
    {
        $this->hInstance = (int) AvisWin32::GetModuleHandleA(0);
        $this->hGuiFont  = (int) AvisWin32::GetStockObject(self::DEFAULT_GUI_FONT);

        $hMdiClient = (int) ($GLOBALS['AVIS_MDICLIENT_HWND'] ?? 0);
        $className  = ($hMdiClient !== 0) ? 'FireGemStudioMdiChild' : 'FireGemStudioHostWnd';

        if (!$this->registerHostClass($className, $hMdiClient !== 0)) {
            return false;
        }

        if ($hMdiClient !== 0) {
            $clsPtr   = AvisDll::utf8Alloc($className);
            $titlePtr = AvisDll::utf8Alloc('FireGem Studio');

            $mcsPtr = AvisDll::alloc(56);
            AvisDll::writeI64($mcsPtr, 0, $clsPtr);
            AvisDll::writeI64($mcsPtr, 8, $titlePtr);
            AvisDll::writeI64($mcsPtr, 16, $this->hInstance);
            AvisDll::writeI32($mcsPtr, 24, 20);
            AvisDll::writeI32($mcsPtr, 28, 20);
            AvisDll::writeI32($mcsPtr, 32, 860);
            AvisDll::writeI32($mcsPtr, 36, 645);
            AvisDll::writeI32($mcsPtr, 40, self::WS_VISIBLE | self::WS_CLIPCHILDREN);
            AvisDll::writeI64($mcsPtr, 48, 0);

            $this->hwndMain = (int) AvisWin32::SendMessageA($hMdiClient, 0x0220, 0, $mcsPtr);

            AvisDll::freeMem($mcsPtr);
            AvisDll::freeMem($titlePtr);
            AvisDll::freeMem($clsPtr);
        } else {
            $this->hwndMain = AvisDll::invokeExport(
                'user32.dll',
                'CreateWindowExA',
                0,
                $className,
                'FireGem Studio — AVIS / CVBPHP v1.4 Local Inference Host',
                self::WS_OVERLAPPEDWINDOW | self::WS_VISIBLE | self::WS_CLIPCHILDREN,
                140,
                80,
                860,
                645,
                0,
                0,
                $this->hInstance,
                0
            );
        }

        if ($this->hwndMain === 0) {
            return false;
        }

        $layout = new FireGemStudioLayout($this->hwndMain, $this->hInstance, $this->hGuiFont);
        $this->controls = $layout->build($this->controller->getConfig());

        AvisWin32::ShowWindow($this->hwndMain, self::SW_SHOWNORMAL);
        AvisWin32::UpdateWindow($this->hwndMain);

        return true;
    }

    private function registerHostClass(string $className, bool $isMdiChild = false): bool
    {
        $defWndProc = $isMdiChild
            ? AvisDll::resolve('user32.dll', 'DefMDIChildProcA')
            : AvisDll::resolve('ntdll.dll', 'NtdllDefWindowProc_A');

        if ($defWndProc === 0) {
            $defWndProc = AvisDll::resolve('user32.dll', 'DefWindowProcA');
        }
        if ($defWndProc === 0) {
            return false;
        }

        $hCursor = (int) AvisWin32::LoadCursorA(0, self::IDC_ARROW);
        $clsPtr  = AvisDll::utf8Alloc($className);

        AvisDll::invokeExport('user32.dll', 'UnregisterClassA', $clsPtr, $this->hInstance);

        $wcPtr = AvisDll::alloc(80);
        AvisDll::writeI32($wcPtr, 0, 80);
        AvisDll::writeI32($wcPtr, 4, 0x0003);
        AvisDll::writeI64($wcPtr, 8, $defWndProc);
        AvisDll::writeI64($wcPtr, 24, $this->hInstance);
        AvisDll::writeI64($wcPtr, 40, $hCursor);
        AvisDll::writeI64($wcPtr, 48, self::COLOR_BTNFACE + 1);
        AvisDll::writeI64($wcPtr, 64, $clsPtr);

        $atom = AvisDll::invokeExport('user32.dll', 'RegisterClassExA', $wcPtr);

        AvisDll::freeMem($wcPtr);
        AvisDll::freeMem($clsPtr);

        return $atom !== 0;
    }

    public function runMessageLoop(): void
    {
        if ((int) ($GLOBALS['AVIS_MDICLIENT_HWND'] ?? 0) !== 0) {
            return;
        }

        $msgPtr = AvisDll::alloc(48);

        $buttonMap = array();
        foreach (array(
            FireGemStudioLayout::IDC_BTN_BROWSE,
            FireGemStudioLayout::IDC_BTN_PROBE,
            FireGemStudioLayout::IDC_BTN_LOAD,
            FireGemStudioLayout::IDC_BTN_UNLOAD,
            FireGemStudioLayout::IDC_BTN_PROMPT,
            FireGemStudioLayout::IDC_BTN_EVENT,
            FireGemStudioLayout::IDC_BTN_SEND,
        ) as $btnId) {
            $hBtn = $this->controls[$btnId] ?? 0;
            if ($hBtn !== 0) {
                $buttonMap[$hBtn] = $btnId;
            }
        }

        $hChatInput = $this->controls[FireGemStudioLayout::IDC_EDIT_INPUT] ?? 0;

        while ((int) AvisWin32::GetMessageA($msgPtr, 0, 0, 0) > 0) {
            $hwndMsg = AvisDll::readI64($msgPtr, 0);
            $message = AvisDll::readI32($msgPtr, 8);
            $wParam  = AvisDll::readI64($msgPtr, 16);
            $lParam  = AvisDll::readI64($msgPtr, 24);

            if ($hwndMsg === $this->hwndMain && ($message === self::WM_CLOSE || $message === self::WM_DESTROY)) {
                AvisWin32::DestroyWindow($this->hwndMain);
                AvisWin32::PostQuitMessage(0);
                break;
            }

            if ($message === self::WM_FG_EVENT_TRIGGER) {
                $this->controller->onNativeEventReceived($wParam, $lParam);
            }

            if ($message === self::WM_KEYDOWN && $hwndMsg === $hChatInput && ($wParam & 0xFF) === self::VK_RETURN) {
                $this->dispatchCommand(FireGemStudioLayout::IDC_BTN_SEND);
                continue;
            }

            AvisWin32::TranslateMessage($msgPtr);
            AvisWin32::DispatchMessageA($msgPtr);

            if ($message === self::WM_LBUTTONUP && isset($buttonMap[$hwndMsg])) {
$this->dispatchCommand($buttonMap[$hwndMsg]);
} elseif ($message === self::WM_COMMAND) {
$this->dispatchCommand($wParam & 0xFFFF);
}
}
AvisDll::freeMem($msgPtr);
}
public function setStatusText(string $text): void
{
$hwnd = $this->controls[FireGemStudioLayout::IDC_LBL_STATUS] ?? 0;
if ($hwnd !== 0) {
AvisWin32::SetWindowTextA($hwnd, $text);
}
}
public function appendChatLine(string $line): void
{
$hChat = $this->controls[FireGemStudioLayout::IDC_EDIT_CHAT] ?? 0;
if ($hChat !== 0) {
$existing = $this->readControlText($hChat, 32768);
$updated  = ($existing === '') ? $line : ($existing . "\r\n\r\n" . $line);
if (strlen($updated) > 56000) {
$updated = substr($updated, -48000);
}
AvisWin32::SetWindowTextA($hChat, $updated);
}
}
public function clearChatInput(): void
{
$hInput = $this->controls[FireGemStudioLayout::IDC_EDIT_INPUT] ?? 0;
if ($hInput !== 0) {
AvisWin32::SetWindowTextA($hInput, '');
}
}
public function appendLogLine(string $line): void
{
$hLog = $this->controls[FireGemStudioLayout::IDC_EDIT_LOG] ?? 0;
if ($hLog !== 0) {
$existing = $this->readControlText($hLog, 16384);
$updated  = ($existing === '') ? $line : ($existing . "\r\n" . $line);
if (strlen($updated) > 28000) {
$updated = substr($updated, -24000);
}
AvisWin32::SetWindowTextA($hLog, $updated);
}
}
    private function browseForGgufFile(): void
    {
        $this->controller->log('Opening GGUF model file picker...');

        $maxFile = 1024;
        $fileBuf = AvisDll::alloc($maxFile);

        $filterStr = "GGUF Models (*.gguf)\0*.gguf\0All Files (*.*)\0*.*\0\0";
        $filterBuf = AvisDll::alloc(strlen($filterStr) + 8);
        $paddedF   = str_pad($filterStr, (strlen($filterStr) + 3) & ~3, "\0");
        for ($i = 0; $i < strlen($paddedF); $i += 4) {
            $chunk = unpack('Vv', substr($paddedF, $i, 4));
            AvisDll::writeI32($filterBuf, $i, (int) $chunk['v']);
        }

        $titlePtr = AvisDll::utf8Alloc('Select GGUF Model File');
        $initDir  = is_dir('E:\\models') ? 'E:\\models' : (is_dir('E:\\') ? 'E:\\' : 'C:\\');
        $dirPtr   = AvisDll::utf8Alloc($initDir);

        $ofnSize = 152;
        $ofnPtr  = AvisDll::alloc($ofnSize);
        AvisDll::writeI32($ofnPtr, 0, $ofnSize);
        AvisDll::writeI64($ofnPtr, 8, 0);
        AvisDll::writeI64($ofnPtr, 16, 0);
        AvisDll::writeI64($ofnPtr, 24, $filterBuf);
        AvisDll::writeI32($ofnPtr, 44, 1);
        AvisDll::writeI64($ofnPtr, 48, $fileBuf);
        AvisDll::writeI32($ofnPtr, 56, $maxFile);
        AvisDll::writeI64($ofnPtr, 72, $dirPtr);
        AvisDll::writeI64($ofnPtr, 80, $titlePtr);
        AvisDll::writeI32($ofnPtr, 88, self::OFN_FILEMUSTEXIST | self::OFN_PATHMUSTEXIST | self::OFN_NOCHANGEDIR);

        $selected = '';
        $ok = (int) AvisRuntime::callDll('comdlg32.dll', 'GetOpenFileNameA', $ofnPtr);
        if ($ok !== 0) {
            $selected = $this->readBufferString($fileBuf, $maxFile);
        }

        AvisDll::freeMem($ofnPtr);
        AvisDll::freeMem($dirPtr);
        AvisDll::freeMem($titlePtr);
        AvisDll::freeMem($filterBuf);
        AvisDll::freeMem($fileBuf);

        if ($selected === '') {
            $escapedDir = str_replace("'", "''", $initDir);
            $q          = chr(39);
            $psCmd      = 'powershell -NoProfile -STA -Command "'
                . 'Add-Type -AssemblyName System.Windows.Forms; '
                . '$d = New-Object System.Windows.Forms.OpenFileDialog; '
                . '$d.InitialDirectory = ' . $q . $escapedDir . $q . '; '
                . '$d.Filter = ' . $q . 'GGUF Models (*.gguf)|*.gguf|All Files (*.*)|*.*' . $q . '; '
                . '$d.Title = ' . $q . 'Select GGUF Model File' . $q . '; '
                . 'if ($d.ShowDialog() -eq [System.Windows.Forms.DialogResult]::OK) { [Console]::Write($d.FileName) }'
                . '" 2>nul';
            $out = shell_exec($psCmd);
            if (is_string($out) && trim($out) !== '') {
                $selected = trim($out);
            }
        }


        if ($selected !== '') {
            $hEdit = $this->controls[FireGemStudioLayout::IDC_EDIT_MODEL] ?? 0;
            if ($hEdit !== 0) {
                AvisWin32::SetWindowTextA($hEdit, $selected);
            }
            $this->controller->log('Selected GGUF file: ' . $selected);

            $choice = (int) AvisWin32::MessageBoxA(
                $this->hwndMain,
                "Selected Model:\n{$selected}\n\nLoad this model now?",
                'FireGem Studio — Model Selected',
                0x24
            );
            if ($choice === 6) {
                $this->controller->onLoadModelClicked($selected);
            }
        } else {
            $this->controller->log('Browse dialog canceled.');
        }
    }

    private function readBufferString(int $ptr, int $maxBytes): string
    {
        if ($ptr === 0) {
            return '';
        }
        $chars = array();
        for ($off = 0; $off < $maxBytes; $off += 4) {
            $word = AvisDll::readI32($ptr, $off);
            for ($s = 0; $s < 4; $s++) {
                $b = ($word >> ($s * 8)) & 0xFF;
                if ($b === 0) {
                    return implode('', $chars);
                }
                array_push($chars, chr($b));
            }
        }
        return implode('', $chars);
    }

    private function readControlText(int $hwnd, int $maxBytes = 4096): string
    {
        if ($hwnd === 0) {
            return '';
        }
        $buf = AvisDll::alloc($maxBytes);
        AvisWin32::GetWindowTextA($hwnd, $buf, $maxBytes);
        $text = $this->readBufferString($buf, $maxBytes);
        AvisDll::freeMem($buf);
        return $text;
    }

    private function dispatchCommand(int $ctrlId): void
    {
        if ($ctrlId === FireGemStudioLayout::IDC_BTN_BROWSE) {
            $this->browseForGgufFile();
        } elseif ($ctrlId === FireGemStudioLayout::IDC_BTN_PROBE) {
            $this->controller->onProbeClicked();
        } elseif ($ctrlId === FireGemStudioLayout::IDC_BTN_LOAD) {
            $path = $this->readControlText($this->controls[FireGemStudioLayout::IDC_EDIT_MODEL] ?? 0, 1024);
            $this->controller->onLoadModelClicked($path);
        } elseif ($ctrlId === FireGemStudioLayout::IDC_BTN_UNLOAD) {
            $this->controller->onUnloadModelClicked();
        } elseif ($ctrlId === FireGemStudioLayout::IDC_BTN_PROMPT) {
            $prompt = $this->readControlText($this->controls[FireGemStudioLayout::IDC_EDIT_PROMPT] ?? 0, 8192);
            $this->controller->onActivatePromptClicked($prompt);
        } elseif ($ctrlId === FireGemStudioLayout::IDC_BTN_EVENT) {
            $evName = $this->readControlText($this->controls[FireGemStudioLayout::IDC_EDIT_EVENT] ?? 0, 256);
            $this->controller->onTriggerEventClicked($evName);
        } elseif ($ctrlId === FireGemStudioLayout::IDC_BTN_SEND) {
            $msg = $this->readControlText($this->controls[FireGemStudioLayout::IDC_EDIT_INPUT] ?? 0, 8192);
            $this->controller->onSendChatClicked($msg);
        }
    }
}
