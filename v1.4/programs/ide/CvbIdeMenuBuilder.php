<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Native Win32 Menu Bar Builder (Powered by AvisMenu)
 * Location: programs\ide\CvbIdeMenuBuilder.php
 */
final class CvbIdeMenuBuilder
{
    public const CMD_RUN          = 101;
    public const CMD_SAVE         = 102;
    public const CMD_EVENT_SUB    = 103;
    public const CMD_CLEAR_FORM   = 104;
    public const CMD_TILE_H       = 105;
    public const CMD_TILE_V       = 106;
    public const CMD_CASCADE      = 107;
    public const CMD_WEB_PREVIEW  = 108;
    public const CMD_REFRESH_TREE = 109;
    public const CMD_EXIT         = 110;
    public const CMD_VIEW_DESIGN  = 111;
    public const CMD_VIEW_CODE    = 112;
    public const CMD_VIEW_CONSOLE = 113;
    public const CMD_WS2_IPIFY    = 114;
    public const CMD_ABOUT        = 115;

    public const TB_BUTTON        = 201;
    public const TB_TEXTBOX       = 202;
    public const TB_LABEL         = 203;
    public const TB_LISTBOX       = 204;
    public const TB_COMBOBOX      = 205;
    public const TB_CHECKBOX      = 206;

    public const BTN_ADD_FILE     = 241;
    public const BTN_REM_FILE     = 242;
    public const BTN_CLEAR_LOG    = 323;
    public const BTN_WS2_GET      = 324;

    public static function buildAndAttach(int $hwndFrame): int
    {
        if ($hwndFrame === 0 || !AvisMenu::init()) {
            return 0;
        }

        $hBar = AvisMenu::createBar();
        if ($hBar === 0) {
            return 0;
        }

        // &File
        $mFile = AvisMenu::createPopup();
        AvisMenu::addItem($mFile, self::BTN_ADD_FILE, "&New Module File\tCtrl+N");
        AvisMenu::addItem($mFile, self::CMD_SAVE, "&Save Active\tCtrl+S");
        AvisMenu::addSeparator($mFile);
        AvisMenu::addItem($mFile, self::CMD_REFRESH_TREE, '&Refresh Project Explorer');
        AvisMenu::addItem($mFile, self::BTN_REM_FILE, '&Remove Selected Build File');
        AvisMenu::addSeparator($mFile);
        AvisMenu::addItem($mFile, self::CMD_EXIT, "E&xit\tAlt+F4");
        AvisMenu::addSubMenu($hBar, $mFile, '&File');

        // &Edit
        $mEdit = AvisMenu::createPopup();
        AvisMenu::addItem($mEdit, self::CMD_EVENT_SUB, 'Add &Event Handler Sub');
        AvisMenu::addItem($mEdit, self::CMD_CLEAR_FORM, '&Clear Form1 Controls');
        AvisMenu::addSeparator($mEdit);
        AvisMenu::addItem($mEdit, self::BTN_CLEAR_LOG, 'Clear C&onsole Output');
        AvisMenu::addSubMenu($hBar, $mEdit, '&Edit');

        // &View
        $mView = AvisMenu::createPopup();
        AvisMenu::addItem($mView, self::CMD_VIEW_DESIGN, 'Form1 [&Design]');
        AvisMenu::addItem($mView, self::CMD_VIEW_CODE, 'Code Editor [&Code]');
        AvisMenu::addItem($mView, self::CMD_VIEW_CONSOLE, 'Console [&DOS + WS2]');
        AvisMenu::addSeparator($mView);
        AvisMenu::addItem($mView, self::CMD_WEB_PREVIEW, 'Live &WebView2 Preview');
        AvisMenu::addSubMenu($hBar, $mView, '&View');

        // &Project
        $mProj = AvisMenu::createPopup();
        AvisMenu::addItem($mProj, self::TB_BUTTON, 'Add &CommandButton');
        AvisMenu::addItem($mProj, self::TB_TEXTBOX, 'Add &TextBox');
        AvisMenu::addItem($mProj, self::TB_LABEL, 'Add &Label');
        AvisMenu::addItem($mProj, self::TB_LISTBOX, 'Add L&istBox');
        AvisMenu::addItem($mProj, self::TB_COMBOBOX, 'Add C&omboBox');
        AvisMenu::addItem($mProj, self::TB_CHECKBOX, 'Add C&heckBox');
        AvisMenu::addSubMenu($hBar, $mProj, '&Project');

        // &Run
        $mRun = AvisMenu::createPopup();
        AvisMenu::addItem($mRun, self::CMD_RUN, "&Start / Compile Form1\tF5");
        AvisMenu::addSeparator($mRun);
        AvisMenu::addItem($mRun, self::BTN_WS2_GET, 'WS2 HTTP GET (&example.com)');
        AvisMenu::addItem($mRun, self::CMD_WS2_IPIFY, 'WS2 Public IP (&api.ipify.org)');
        AvisMenu::addSubMenu($hBar, $mRun, '&Run');

        // &Window
        $mWin = AvisMenu::createPopup();
        AvisMenu::addItem($mWin, self::CMD_TILE_V, 'Tile &Vertically');
        AvisMenu::addItem($mWin, self::CMD_TILE_H, 'Tile &Horizontally');
        AvisMenu::addItem($mWin, self::CMD_CASCADE, '&Cascade Windows');
        AvisMenu::addSubMenu($hBar, $mWin, '&Window');

        // &Help
        $mHelp = AvisMenu::createPopup();
        AvisMenu::addItem($mHelp, self::CMD_ABOUT, '&About CVBPHP v1.4 Studio');
        AvisMenu::addSubMenu($hBar, $mHelp, '&Help');

        AvisMenu::attachToWindow($hwndFrame, $hBar);
        AvisTracker::bind('CVB_IDE_MENUBAR', $hBar);

        return $hBar;
    }
}
