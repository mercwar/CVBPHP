<?php
declare(strict_types=1);

/**
 * AVIS / CVBPHP v1.4 — FireGem Studio Win32 Controls & Chat Layout Builder Class
 */
final class FireGemStudioLayout
{
    public const IDC_EDIT_MODEL  = 1001;
    public const IDC_BTN_PROBE   = 1002;
    public const IDC_BTN_LOAD    = 1003;
    public const IDC_BTN_UNLOAD  = 1004;
    public const IDC_EDIT_PROMPT = 1005;
    public const IDC_BTN_PROMPT  = 1006;
    public const IDC_EDIT_EVENT  = 1007;
    public const IDC_BTN_EVENT   = 1008;
    public const IDC_EDIT_LOG    = 1009;
    public const IDC_LBL_STATUS  = 1010;
    public const IDC_EDIT_CHAT   = 1011;
    public const IDC_EDIT_INPUT  = 1012;
    public const IDC_BTN_SEND    = 1013;
    public const IDC_BTN_BROWSE  = 1014;

    private const WS_VISIBLE       = 0x10000000;
    private const WS_CHILD         = 0x40000000;
    private const WS_TABSTOP       = 0x00010000;
    private const WS_VSCROLL       = 0x00200000;
    private const WS_EX_CLIENTEDGE = 0x00000200;

    private const ES_LEFT          = 0x0000;
    private const ES_MULTILINE     = 0x0004;
    private const ES_AUTOHSCROLL   = 0x0080;
    private const ES_AUTOVSCROLL   = 0x0040;
    private const ES_READONLY      = 0x0800;

    private const BS_PUSHBUTTON    = 0x00000000;
    private const BS_DEFPUSHBUTTON = 0x00000001;
    private const WM_SETFONT       = 0x0030;

    private int $hwndParent;
    private int $hInstance;
    private int $hGuiFont;

    /** @var array<int, int> */
    private array $controls = [];

    public function __construct(int $hwndParent, int $hInstance, int $hGuiFont)
    {
        $this->hwndParent = $hwndParent;
        $this->hInstance  = $hInstance;
        $this->hGuiFont   = $hGuiFont;
    }

    /**
     * @param array<string, mixed> $cfg
     * @return array<int, int>
     */
    public function build(array $cfg): array
    {
        /* Row 1: GGUF Model Path (16..460) + Browse (466..540) + Probe (546..661) + Load (668..754) + Unload (760..834) */
        $this->addControl(0, 'STATIC', 'GGUF Model Path (E:\\):', self::WS_CHILD | self::WS_VISIBLE, 16, 12, 160, 18, 0);
        $this->controls[self::IDC_EDIT_MODEL] = $this->addControl(
            self::WS_EX_CLIENTEDGE, 'EDIT', (string) $cfg['default_model'],
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::ES_LEFT | self::ES_AUTOHSCROLL,
            16, 32, 444, 26, self::IDC_EDIT_MODEL
        );
        $this->controls[self::IDC_BTN_BROWSE] = $this->addControl(
            0, 'BUTTON', 'Browse...',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::BS_PUSHBUTTON,
            466, 31, 74, 28, self::IDC_BTN_BROWSE
        );
        $this->controls[self::IDC_BTN_PROBE] = $this->addControl(
            0, 'BUTTON', 'Probe Drives/RAM',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::BS_PUSHBUTTON,
            546, 31, 115, 28, self::IDC_BTN_PROBE
        );
        $this->controls[self::IDC_BTN_LOAD] = $this->addControl(
            0, 'BUTTON', 'Load Model',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::BS_DEFPUSHBUTTON,
            668, 31, 86, 28, self::IDC_BTN_LOAD
        );
        $this->controls[self::IDC_BTN_UNLOAD] = $this->addControl(
            0, 'BUTTON', 'Unload',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::BS_PUSHBUTTON,
            760, 31, 74, 28, self::IDC_BTN_UNLOAD
        );

        /* Row 2: System Prompt */
        $this->addControl(0, 'STATIC', 'System Prompt (Session CData):', self::WS_CHILD | self::WS_VISIBLE, 16, 66, 240, 18, 0);
        $this->controls[self::IDC_EDIT_PROMPT] = $this->addControl(
            self::WS_EX_CLIENTEDGE, 'EDIT', (string) $cfg['default_prompt'],
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::ES_LEFT | self::ES_MULTILINE | self::ES_AUTOVSCROLL | self::WS_VSCROLL,
            16, 86, 695, 52, self::IDC_EDIT_PROMPT
        );
        $this->controls[self::IDC_BTN_PROMPT] = $this->addControl(
            0, 'BUTTON', 'Activate Prompt',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::BS_PUSHBUTTON,
            720, 86, 114, 52, self::IDC_BTN_PROMPT
        );

        /* Row 3: AVIS Event Identifier + Status */
        $this->addControl(0, 'STATIC', 'AVIS Event:', self::WS_CHILD | self::WS_VISIBLE, 16, 150, 72, 20, 0);
        $this->controls[self::IDC_EDIT_EVENT] = $this->addControl(
            self::WS_EX_CLIENTEDGE, 'EDIT', (string) $cfg['default_event'],
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::ES_LEFT | self::ES_AUTOHSCROLL,
            92, 147, 250, 24, self::IDC_EDIT_EVENT
        );
        $this->controls[self::IDC_BTN_EVENT] = $this->addControl(
            0, 'BUTTON', 'Fire Event',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::BS_PUSHBUTTON,
            350, 146, 95, 26, self::IDC_BTN_EVENT
        );
        $this->controls[self::IDC_LBL_STATUS] = $this->addControl(
            0, 'STATIC', 'Session: ' . $cfg['session_id'] . ' | Model: UNLOADED',
            self::WS_CHILD | self::WS_VISIBLE,
            460, 150, 374, 22, self::IDC_LBL_STATUS
        );

        /* Row 4: FireGem Chat Conversation Box */
        $this->addControl(0, 'STATIC', 'FireGem Chat:', self::WS_CHILD | self::WS_VISIBLE, 16, 180, 160, 18, 0);
        $this->controls[self::IDC_EDIT_CHAT] = $this->addControl(
            self::WS_EX_CLIENTEDGE, 'EDIT', '',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_VSCROLL | self::ES_LEFT | self::ES_MULTILINE | self::ES_AUTOVSCROLL | self::ES_READONLY,
            16, 200, 818, 210, self::IDC_EDIT_CHAT
        );

        /* Row 5: Chat Input + Send Button */
        $this->controls[self::IDC_EDIT_INPUT] = $this->addControl(
            self::WS_EX_CLIENTEDGE, 'EDIT', '',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::ES_LEFT | self::ES_AUTOHSCROLL,
            16, 418, 700, 28, self::IDC_EDIT_INPUT
        );
        $this->controls[self::IDC_BTN_SEND] = $this->addControl(
            0, 'BUTTON', 'Send',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_TABSTOP | self::BS_DEFPUSHBUTTON,
            724, 417, 110, 30, self::IDC_BTN_SEND
        );

        /* Row 6: Telemetry & CData Event Log */
        $this->addControl(0, 'STATIC', 'Telemetry & CData Event Log:', self::WS_CHILD | self::WS_VISIBLE, 16, 454, 240, 18, 0);
        $this->controls[self::IDC_EDIT_LOG] = $this->addControl(
            self::WS_EX_CLIENTEDGE, 'EDIT', '',
            self::WS_CHILD | self::WS_VISIBLE | self::WS_VSCROLL | self::ES_LEFT | self::ES_MULTILINE | self::ES_AUTOVSCROLL | self::ES_READONLY,
            16, 474, 818, 120, self::IDC_EDIT_LOG
        );

        return $this->controls;
    }

    private function addControl(int $exStyle, string $cls, string $text, int $style, int $x, int $y, int $w, int $h, int $id): int
    {
        $hwnd = AvisDll::invokeExport(
            'user32.dll',
            'CreateWindowExA',
            $exStyle,
            $cls,
            $text,
            $style,
            $x,
            $y,
            $w,
            $h,
            $this->hwndParent,
            $id,
            $this->hInstance,
            0
        );

        if ($hwnd !== 0 && $this->hGuiFont !== 0) {
            AvisWin32::SendMessageA($hwnd, self::WM_SETFONT, $this->hGuiFont, 1);
        }
        return $hwnd;
    }
}
