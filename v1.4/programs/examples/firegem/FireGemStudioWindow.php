<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — FireGem Studio Win32 Window & Chat Message Loop Class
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

    private FireGemStudio $controller;

    private int $hInstance = 0;
    private int $hGuiFont  = 0;
    private int $hwndMain  = 0;

    /** @var array<int, int> */
    private array $controls = [];

    public function __construct(FireGemStudio $controller)
    {
        $this->controller = $controller;
    }

    public function getHwnd(): int
    {
        return $this->hwndMain;
    }

    public function create(): bool
    {
        $this->hInstance = (int) AvisWin32::GetModuleHandleA(0);
        $this->hGuiFont  = (int) AvisWin32::GetStockObject(self::DEFAULT_GUI_FONT);

        $className = 'FireGemStudioHostWnd';
        if (!$this->registerHostClass($className)) {
            return false;
        }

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

        if ($this->hwndMain === 0) {
            return false;
        }

        $layout = new FireGemStudioLayout($this->hwndMain, $this->hInstance, $this->hGuiFont);
        $this->controls = $layout->build($this->controller->getConfig());

        $hArrow = (int) AvisWin32::LoadCursorA(0, self::IDC_ARROW);
        if ($hArrow !== 0) {
            AvisWin32::SetCursor($hArrow);
        }

        AvisWin32::ShowWindow($this->hwndMain, self::SW_SHOWNORMAL);
        AvisWin32::UpdateWindow($this->hwndMain);

        return true;
    }

    private function registerHostClass(string $className): bool
    {
        $defWndProc = AvisDll::resolve('ntdll.dll', 'NtdllDefWindowProc_A');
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
        $msgPtr = AvisDll::alloc(48);

        $buttonMap = [];
        foreach ([
            FireGemStudioLayout::IDC_BTN_PROBE,
            FireGemStudioLayout::IDC_BTN_LOAD,
            FireGemStudioLayout::IDC_BTN_UNLOAD,
            FireGemStudioLayout::IDC_BTN_PROMPT,
            FireGemStudioLayout::IDC_BTN_EVENT,
            FireGemStudioLayout::IDC_BTN_SEND,
        ] as $btnId) {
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

            /* Submit chat message when pressing Enter inside the chat input box */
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

    private function readControlText(int $hwnd, int $maxBytes = 4096): string
    {
        if ($hwnd === 0) {
            return '';
        }
        $buf = AvisDll::alloc($maxBytes);
        AvisWin32::GetWindowTextA($hwnd, $buf, $maxBytes);

        $chars = [];
        for ($off = 0; $off < $maxBytes; $off += 4) {
            $word = AvisDll::readI32($buf, $off);
            for ($s = 0; $s < 4; $s++) {
                $b = ($word >> ($s * 8)) & 0xFF;
                if ($b === 0) {
                    AvisDll::freeMem($buf);
                    return implode('', $chars);
                }
                $chars[] = chr($b);
            }
        }
        AvisDll::freeMem($buf);
        return implode('', $chars);
    }

    private function dispatchCommand(int $ctrlId): void
    {
        if ($ctrlId === FireGemStudioLayout::IDC_BTN_PROBE) {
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
