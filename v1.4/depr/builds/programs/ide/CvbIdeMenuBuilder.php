<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Top Win32 Menu Bar & Command ID Registry
 * Location: programs\ide\CvbIdeMenuBuilder.php
 */
final class CvbIdeMenuBuilder
{
    public const CMD_NEW_FORM    = 1001;
    public const CMD_SAVE        = 1002;
    public const CMD_EXIT        = 1003;

    public const CMD_RUN         = 1010;
    public const CMD_WEB_PREVIEW = 1011;
    public const CMD_ICON_TOOL   = 1012;

    public const CMD_TILE_V      = 1020;
    public const CMD_TILE_H      = 1021;
    public const CMD_CASCADE     = 1022;

    public const TB_BUTTON       = 1101;
    public const TB_TEXTBOX      = 1102;
    public const TB_LABEL        = 1103;
    public const TB_LISTBOX      = 1104;
    public const TB_COMBOBOX     = 1105;
    public const TB_CHECKBOX     = 1106;

    public const BTN_ADD_FILE    = 1201;
    public const BTN_REM_FILE    = 1202;
    public const BTN_WS2_GET     = 1203;
    public const BTN_CLEAR_LOG   = 1204;

    public static function buildAndAttach(int $hwndFrame): int
    {
        $hBar = AvisMenu::createBar();
        if ($hBar === 0) {
            return 0;
        }

        $hFile = AvisMenu::createPopup();
        AvisMenu::addItem($hFile, self::CMD_NEW_FORM, '&New Form');
        AvisMenu::addItem($hFile, self::CMD_SAVE, '&Save && Compile .avis');
        AvisMenu::addSeparator($hFile);
        AvisMenu::addItem($hFile, self::CMD_EXIT, 'E&xit');
        self::attachPopup($hBar, $hFile, '&File');

        $hRun = AvisMenu::createPopup();
        AvisMenu::addItem($hRun, self::CMD_RUN, '&Run Project (F5)');
        AvisMenu::addItem($hRun, self::CMD_WEB_PREVIEW, 'Open &WebView2 Preview');
        AvisMenu::addSeparator($hRun);
        AvisMenu::addItem($hRun, self::CMD_ICON_TOOL, 'Custom &Icon && Asset Stager...');
        self::attachPopup($hBar, $hRun, '&Project');

        $hWin = AvisMenu::createPopup();
        AvisMenu::addItem($hWin, self::CMD_TILE_V, '&Arrange Studio Layout');
        AvisMenu::addItem($hWin, self::CMD_TILE_H, 'Tile &Horizontally');
        AvisMenu::addItem($hWin, self::CMD_CASCADE, '&Cascade Windows');
        self::attachPopup($hBar, $hWin, '&Window');

        if (method_exists(AvisMenu::class, 'attachToWindow')) {
            AvisMenu::attachToWindow($hwndFrame, $hBar);
        } elseif (method_exists(AvisMenu::class, 'setBar')) {
            AvisMenu::setBar($hwndFrame, $hBar);
        } else {
            AvisWin32::SetMenu($hwndFrame, $hBar);
            AvisWin32::DrawMenuBar($hwndFrame);
        }

        return $hBar;
    }

    private static function attachPopup(int $hBar, int $hPopup, string $label): void
    {
        if (method_exists(AvisMenu::class, 'addPopup')) {
            AvisMenu::addPopup($hBar, $hPopup, $label);
            return;
        }
        // MF_POPUP = 0x0010, MF_STRING = 0x0000
        AvisWin32::AppendMenuA($hBar, 0x0010, $hPopup, $label);
    }
}
