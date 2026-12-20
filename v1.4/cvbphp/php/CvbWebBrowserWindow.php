<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWebBrowserChrome.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbWebBrowserStorage.php';

class CvbWebBrowserWindow
{
    public const WM_MDICREATE     = 0x0220;
    public const WM_MDIDESTROY    = 0x0221;
    public const WM_MDIACTIVATE   = 0x0222;
    public const WM_GETTEXT       = 0x000D;
    public const WM_SETTEXT       = 0x000C;
    public const WM_SETFONT       = 0x0030;
    public const WM_COMMAND       = 0x0111;
    public const WM_KEYDOWN       = 0x0100;
    public const WM_LBUTTONDOWN   = 0x0201;
    public const WM_LBUTTONUP     = 0x0202;
    public const CBS_DROPDOWN     = 0x0002;
    public const CBS_AUTOHSCROLL  = 0x0040;
    public const CBN_SELCHANGE    = 1;
    public const CB_GETCURSEL     = 0x0147;
    public const CB_GETLBTEXT     = 0x0148;
    public const WS_CHILD         = 0x40000000;
    public const WS_VISIBLE       = 0x10000000;
    public const WS_VSCROLL       = 0x00200000;
    public const WS_CLIPSIBLINGS  = 0x04000000;
    public const WS_CLIPCHILDREN  = 0x02000000;

    public const IDC_BTN_BACK      = 8801;
    public const IDC_BTN_FWD       = 8802;
    public const IDC_BTN_RELOAD    = 8803;
    public const IDC_BTN_STOP      = 8804;
    public const IDC_COMBO_URL     = 8805;
    public const IDC_BTN_GO        = 8806;
    public const IDC_BTN_ADDBOOK   = 8807;
    public const IDC_COMBO_BOOKS   = 8808;
    public const IDC_BTN_DEVTOOLS  = 8809;

    private static bool $wv2Booted = false;

    /** @var array<int, array<string, int|string>> */
    public static array $browsers = array();

    private static function ensureWv2Booted(object $bridge): void
    {
        if (self::$wv2Booted) {
            return;
        }

        $userDataDir = CvbWebBrowserStorage::getStorageDir();

        $bridge->callWin32('kernel32.dll', 'SetEnvironmentVariableA', array('WEBVIEW2_USER_DATA_FOLDER', $userDataDir));

        $bridge->callRedist('avis_dll.dll', 'AvisDll_LoadA', array('WebView2Loader.dll'));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_LoadA', array('avis_wv2_headless.dll'));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_LoadA', array('avis_wv2_head.dll'));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_LoadA', array('avis_wv2.dll'));

        $bridge->callRedist('avis_wv2.dll', 'AvisWv2_InitHeadlessA', array($userDataDir, ''));
        self::$wv2Booted = true;
    }


    public static function openBrowserMdi(object $ideForm, string $initialUrl = 'https://google.com'): int
    {
        $bridge     = $ideForm->bridge;
        $hwndClient = (int) ($ideForm->hwndMdiClient ?? 0);
        if ($hwndClient === 0) {
            return 0;
        }

        self::ensureWv2Booted($bridge);

        $rectPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
        $bridge->callWin32('user32.dll', 'GetClientRect', array($hwndClient, $rectPtr));
        $mdiW = max(560, (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 8)));
        $mdiH = max(360, (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 12)));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));

        $initW = min(940, max(540, $mdiW - 36));
        $initH = min(600, max(340, $mdiH - 36));

        $clsPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array('STATIC'));
        $titlePtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Utf8Alloc', array('Dark-Com WebView2 Browser - ' . $initialUrl));
        $mcsPtr   = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(56));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($mcsPtr, 56));

        $childStyle = self::WS_CHILD | self::WS_VISIBLE | self::WS_CLIPSIBLINGS | self::WS_CLIPCHILDREN | 0x00CF0000;
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($mcsPtr, 0, $clsPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($mcsPtr, 8, $titlePtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI64', array($mcsPtr, 16, 0));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($mcsPtr, 24, 16));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($mcsPtr, 28, 16));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($mcsPtr, 32, $initW));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($mcsPtr, 36, $initH));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_WriteI32', array($mcsPtr, 40, $childStyle));

        $hwndChild = (int) $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDICREATE, 0, $mcsPtr));

        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($mcsPtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($titlePtr));
        $bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($clsPtr));

        if ($hwndChild === 0) {
            return 0;
        }

        if (class_exists('CvbWindowTracker')) {
            CvbWindowTracker::$windows['wv2_' . $hwndChild] = array(
                'hwnd'       => $hwndChild,
                'hwndEditor' => 0,
                'filePath'   => '',
                'title'      => 'Dark-Com WebView2 Browser',
                'kind'       => 'browser',
            );
        }

        $hFont      = (int) $bridge->callWin32('gdi32.dll', 'GetStockObject', array(17));
        $btnStyle   = self::WS_CHILD | self::WS_VISIBLE | self::WS_CLIPSIBLINGS;
        $comboStyle = $btnStyle | self::WS_VSCROLL | self::CBS_DROPDOWN | self::CBS_AUTOHSCROLL;

        $hBack      = self::createChildCtrl($bridge, $hwndChild, 'BUTTON', '<', 4, 4, 26, 26, self::IDC_BTN_BACK, $btnStyle, $hFont);
        $hFwd       = self::createChildCtrl($bridge, $hwndChild, 'BUTTON', '>', 32, 4, 26, 26, self::IDC_BTN_FWD, $btnStyle, $hFont);
        $hReload    = self::createChildCtrl($bridge, $hwndChild, 'BUTTON', 'Reload', 60, 4, 52, 26, self::IDC_BTN_RELOAD, $btnStyle, $hFont);
        $hStop      = self::createChildCtrl($bridge, $hwndChild, 'BUTTON', 'Stop', 114, 4, 42, 26, self::IDC_BTN_STOP, $btnStyle, $hFont);
        $hUrlCombo  = self::createChildCtrl($bridge, $hwndChild, 'COMBOBOX', $initialUrl, 160, 4, 420, 240, self::IDC_COMBO_URL, $comboStyle, $hFont);
        $hGo        = self::createChildCtrl($bridge, $hwndChild, 'BUTTON', 'Go', 584, 4, 38, 26, self::IDC_BTN_GO, $btnStyle, $hFont);
        $hAddBook   = self::createChildCtrl($bridge, $hwndChild, 'BUTTON', '+Fav', 626, 4, 44, 26, self::IDC_BTN_ADDBOOK, $btnStyle, $hFont);
        $hBookCombo = self::createChildCtrl($bridge, $hwndChild, 'COMBOBOX', 'Bookmarks...', 674, 4, 150, 240, self::IDC_COMBO_BOOKS, $comboStyle, $hFont);
        $hDev       = self::createChildCtrl($bridge, $hwndChild, 'BUTTON', 'Dev', 828, 4, 42, 26, self::IDC_BTN_DEVTOOLS, $btnStyle, $hFont);

        $hUrlEdit = (int) $bridge->callWin32('user32.dll', 'FindWindowExA', array($hUrlCombo, 0, 'EDIT', 0));

        CvbWebBrowserStorage::recordHistory($initialUrl);
        CvbWebBrowserStorage::populateHistoryCombo($bridge, $hUrlCombo, $initialUrl);
        CvbWebBrowserStorage::populateBookmarkCombo($bridge, $hBookCombo);

        $barH  = 34;
        $hView = (int) $bridge->callRedist('avis_wv2.dll', 'AvisWv2_AttachHead', array($hwndChild, 0, $barH, $initW, max(160, $initH - $barH)));
        if ($hView !== 0) {
            $bridge->callRedist('avis_wv2.dll', 'AvisWv2_ShowHead', array($hView, 1));
            $bridge->callRedist('avis_wv2.dll', 'AvisWv2_NavigateA', array($hView, $initialUrl));
        }

        self::$browsers[$hwndChild] = array(
            'hwndChild'  => $hwndChild,
            'hwndClient' => $hwndClient,
            'hView'      => $hView,
            'hBack'      => $hBack,
            'hFwd'       => $hFwd,
            'hReload'    => $hReload,
            'hStop'      => $hStop,
            'hUrlCombo'  => $hUrlCombo,
            'hUrlEdit'   => $hUrlEdit,
            'hGo'        => $hGo,
            'hAddBook'   => $hAddBook,
            'hBookCombo' => $hBookCombo,
            'hDev'       => $hDev,
            'lastUrl'    => $initialUrl,
            'lastTitle'  => $initialUrl,
        );

        self::layoutBrowser($bridge, $hwndChild);
        $bridge->callWin32('user32.dll', 'ShowWindow', array($hwndChild, 5));
        $bridge->callWin32('user32.dll', 'UpdateWindow', array($hwndChild));
        $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIACTIVATE, $hwndChild, 0));

        if (class_exists('CvbWindowBrowser')) {
            CvbWindowBrowser::refreshIcons($bridge);
        }

        return $hwndChild;
    }

    public static function closeBrowserMdi(object $bridge, int $hwndChild): void
    {
        if (!isset(self::$browsers[$hwndChild])) {
            return;
        }
        $meta       = self::$browsers[$hwndChild];
        $hView      = (int) ($meta['hView'] ?? 0);
        $hwndClient = (int) ($meta['hwndClient'] ?? 0);

        if ($hView !== 0) {
            $bridge->callRedist('avis_wv2.dll', 'AvisWv2_Close', array($hView));
        }

        unset(self::$browsers[$hwndChild]);
        if (class_exists('CvbWindowTracker')) {
            unset(CvbWindowTracker::$windows['wv2_' . $hwndChild]);
        }

        if ((int) $bridge->callWin32('user32.dll', 'IsWindow', array($hwndChild)) !== 0) {
            if ($hwndClient !== 0) {
                $bridge->callWin32('user32.dll', 'SendMessageA', array($hwndClient, self::WM_MDIDESTROY, $hwndChild, 0));
            } else {
                $bridge->callWin32('user32.dll', 'DestroyWindow', array($hwndChild));
            }
        }

        if (class_exists('CvbWindowBrowser')) {
CvbWindowBrowser::refreshIcons($bridge);
}
}
public static function layoutBrowser(object $bridge, int $hwndChild): void
{
if (!isset(self::$browsers[$hwndChild])) {
return;
}
$meta = self::$browsers[$hwndChild];
$rectPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(16));
$bridge->callWin32('user32.dll', 'GetClientRect', array($hwndChild, $rectPtr));
$cw = max(440, (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 8)));
$ch = max(220, (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($rectPtr, 12)));
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($rectPtr));
$leftEnd  = 160;
$goW      = 36;
$favW     = 42;
$devW     = 38;
$bookW    = ($cw >= 700) ? 148 : 104;
$rightTot = $goW + 4 + $favW + 4 + $bookW + 4 + $devW + 4;
$urlW     = max(100, $cw - $leftEnd - $rightTot);
$rx       = $leftEnd + $urlW + 4;
$bridge->callWin32('user32.dll', 'MoveWindow', array((int) $meta['hUrlCombo'], $leftEnd, 4, $urlW, 240, 1));
$bridge->callWin32('user32.dll', 'MoveWindow', array((int) $meta['hGo'], $rx, 4, $goW, 26, 1));
$bridge->callWin32('user32.dll', 'MoveWindow', array((int) $meta['hAddBook'], $rx + $goW + 4, 4, $favW, 26, 1));
$bridge->callWin32('user32.dll', 'MoveWindow', array((int) $meta['hBookCombo'], $rx + $goW + 4 + $favW + 4, 4, $bookW, 240, 1));
$bridge->callWin32('user32.dll', 'MoveWindow', array((int) $meta['hDev'], $rx + $goW + 4 + $favW + 4 + $bookW + 4, 4, $devW, 26, 1));
$hView = (int) $meta['hView'];
if ($hView !== 0) {
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_ResizeHead', array($hView, 0, 34, $cw, max(120, $ch - 34)));
}
}
public static function tickAll(object $bridge, int $msgHwnd = 0, int $uMsg = 0, int $wParam = 0, int $lParam = 0): bool
{
if (empty(self::$browsers)) {
CvbWebBrowserChrome::resetMouseState();
return false;
}
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_PumpEvents', array(8));
foreach (self::$browsers as $hwndChild => $meta) {
if ((int) $bridge->callWin32('user32.dll', 'IsWindow', array($hwndChild)) === 0) {
self::closeBrowserMdi($bridge, $hwndChild);
continue;
}
$hView      = (int) $meta['hView'];
$hUrlCombo  = (int) $meta['hUrlCombo'];
$hUrlEdit   = (int) $meta['hUrlEdit'];
$hBookCombo = (int) $meta['hBookCombo'];
$hwndClient = (int) ($meta['hwndClient'] ?? 0);
// 1. Focus address bar when clicked
if ($uMsg === self::WM_LBUTTONDOWN && ($msgHwnd === $hUrlEdit || $msgHwnd === $hUrlCombo)) {
$targetFocus = ($hUrlEdit !== 0) ? $hUrlEdit : $hUrlCombo;
$bridge->callWin32('user32.dll', 'SetFocus', array($targetFocus));
}
// 2. Direct toolbar button clicks (WM_LBUTTONUP on the button HWND)
if ($uMsg === self::WM_LBUTTONUP && $msgHwnd !== 0 && $hView !== 0) {
if ($msgHwnd === (int) $meta['hBack']) {
self::executeToolbarAction($bridge, $hwndChild, self::IDC_BTN_BACK);
return true;
}
if ($msgHwnd === (int) $meta['hFwd']) {
self::executeToolbarAction($bridge, $hwndChild, self::IDC_BTN_FWD);
return true;
}
if ($msgHwnd === (int) $meta['hReload']) {
self::executeToolbarAction($bridge, $hwndChild, self::IDC_BTN_RELOAD);
return true;
}
if ($msgHwnd === (int) $meta['hStop']) {
self::executeToolbarAction($bridge, $hwndChild, self::IDC_BTN_STOP);
return true;
}
if ($msgHwnd === (int) $meta['hGo']) {
self::executeToolbarAction($bridge, $hwndChild, self::IDC_BTN_GO);
return true;
}
if ($msgHwnd === (int) $meta['hAddBook']) {
self::executeToolbarAction($bridge, $hwndChild, self::IDC_BTN_ADDBOOK);
return true;
}
if ($msgHwnd === (int) $meta['hDev']) {
self::executeToolbarAction($bridge, $hwndChild, self::IDC_BTN_DEVTOOLS);
return true;
}
}
// 3. Enter key in address bar
if (($msgHwnd === $hUrlEdit || $msgHwnd === $hUrlCombo) && $uMsg === self::WM_KEYDOWN && ($wParam & 0xFFFF) === 0x0D) {
self::navigateFromAddressBar($bridge, $hwndChild);
return true;
}
// 4. ComboBox selection & WM_COMMAND fallback
if ($msgHwnd === $hwndChild && $uMsg === self::WM_COMMAND && $hView !== 0) {
$ctrlId     = $wParam & 0xFFFF;
$notifyCode = ($wParam >> 16) & 0xFFFF;
if ($ctrlId === self::IDC_COMBO_URL && $notifyCode === self::CBN_SELCHANGE) {
$picked = self::readComboSelection($bridge, $hUrlCombo);
if ($picked !== '') {
$bridge->callWin32('user32.dll', 'SetWindowTextA', array($hUrlCombo, $picked));
self::navigateToUrl($bridge, $hwndChild, $picked);
}
return true;
}
if ($ctrlId === self::IDC_COMBO_BOOKS && $notifyCode === self::CBN_SELCHANGE) {
$picked = self::readComboSelection($bridge, $hBookCombo);
if ($picked !== '') {
$parts = explode('|', $picked);
$bmUrl = trim((string) end($parts));
if ($bmUrl !== '') {
$bridge->callWin32('user32.dll', 'SetWindowTextA', array($hUrlCombo, $bmUrl));
self::navigateToUrl($bridge, $hwndChild, $bmUrl);
}
}
$bridge->callWin32('user32.dll', 'SetWindowTextA', array($hBookCombo, 'Bookmarks...'));
return true;
}
if ($notifyCode === 0 && $ctrlId >= self::IDC_BTN_BACK && $ctrlId <= self::IDC_BTN_DEVTOOLS) {
self::executeToolbarAction($bridge, $hwndChild, $ctrlId);
return true;
}
}
// 5. Window chrome (title bar drag, border resize, minimize, maximize, close)
if (CvbWebBrowserChrome::handleWindowChrome($bridge, $hwndChild, $hwndClient, $msgHwnd, $uMsg, $wParam)) {
return true;
}
if ($msgHwnd === $hwndChild && ($uMsg === 0x0005 || $uMsg === 0x0047)) {
self::layoutBrowser($bridge, $hwndChild);
}
if ($hView !== 0) {
$curUrl = self::readWv2StringA($bridge, 'AvisWv2_GetUrlA', $hView);
if ($curUrl !== '' && $curUrl !== $meta['lastUrl']) {
self::$browsers[$hwndChild]['lastUrl'] = $curUrl;
CvbWebBrowserStorage::recordHistory($curUrl);
$hFocus = (int) $bridge->callWin32('user32.dll', 'GetFocus', array());
if ($hFocus !== $hUrlEdit && $hFocus !== $hUrlCombo) {
CvbWebBrowserStorage::populateHistoryCombo($bridge, $hUrlCombo, $curUrl);
}
}
$pageTitle = self::readWv2StringA($bridge, 'AvisWv2_GetTitleA', $hView);
if ($pageTitle !== '' && $pageTitle !== ($meta['lastTitle'] ?? '')) {
self::$browsers[$hwndChild]['lastTitle'] = $pageTitle;
$bridge->callWin32('user32.dll', 'SetWindowTextA', array($hwndChild, $pageTitle . ' - Dark-Com Browser'));
}
}
}
return false;
}
private static function executeToolbarAction(object $bridge, int $hwndChild, int $ctrlId): void
{
if (!isset(self::$browsers[$hwndChild])) {
return;
}
$meta       = self::$browsers[$hwndChild];
$hView      = (int) $meta['hView'];
$hBookCombo = (int) $meta['hBookCombo'];
if ($hView === 0) {
return;
}
if ($ctrlId === self::IDC_BTN_BACK) {
$outBuf = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(64));
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_ExecScriptA', array($hView, 'history.back()', $outBuf, 64, 1000));
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($outBuf));
} elseif ($ctrlId === self::IDC_BTN_FWD) {
$outBuf = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(64));
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_ExecScriptA', array($hView, 'history.forward()', $outBuf, 64, 1000));
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($outBuf));
} elseif ($ctrlId === self::IDC_BTN_RELOAD) {
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_Reload', array($hView));
} elseif ($ctrlId === self::IDC_BTN_STOP) {
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_Stop', array($hView));
} elseif ($ctrlId === self::IDC_BTN_GO) {
self::navigateFromAddressBar($bridge, $hwndChild);
} elseif ($ctrlId === self::IDC_BTN_ADDBOOK) {
$curUrl   = (string) ($meta['lastUrl'] ?? '');
$curTitle = (string) ($meta['lastTitle'] ?? $curUrl);
CvbWebBrowserStorage::addBookmark($curTitle, $curUrl);
CvbWebBrowserStorage::populateBookmarkCombo($bridge, $hBookCombo);
} elseif ($ctrlId === self::IDC_BTN_DEVTOOLS) {
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_OpenDevTools', array($hView));
}
}
private static function navigateFromAddressBar(object $bridge, int $hwndChild): void
{
if (!isset(self::$browsers[$hwndChild])) {
return;
}
$meta       = self::$browsers[$hwndChild];
$hUrlCombo  = (int) $meta['hUrlCombo'];
$hUrlEdit   = (int) ($meta['hUrlEdit'] ?? 0);
$targetHwnd = ($hUrlEdit !== 0) ? $hUrlEdit : $hUrlCombo;
if ($targetHwnd === 0) {
return;
}
$bufPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(2048));
$bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($bufPtr, 2048));
$len = (int) $bridge->callWin32('user32.dll', 'SendMessageA', array($targetHwnd, self::WM_GETTEXT, 2040, $bufPtr));
$url = self::readAsciiBuffer($bridge, $bufPtr, max(0, $len));
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($bufPtr));
self::navigateToUrl($bridge, $hwndChild, $url);
}
private static function navigateToUrl(object $bridge, int $hwndChild, string $url): void
{
if (!isset(self::$browsers[$hwndChild])) {
return;
}
$meta      = self::$browsers[$hwndChild];
$hView     = (int) $meta['hView'];
$hUrlCombo = (int) $meta['hUrlCombo'];
if ($hView === 0) {
return;
}
$url = trim($url);
if ($url === '') {
return;
}
if (!preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*://#', $url)) {
$url = 'https://' . $url;
}
self::$browsers[$hwndChild]['lastUrl'] = $url;
CvbWebBrowserStorage::recordHistory($url);
CvbWebBrowserStorage::populateHistoryCombo($bridge, $hUrlCombo, $url);
$bridge->callRedist('avis_wv2.dll', 'AvisWv2_NavigateA', array($hView, $url));
}
private static function readComboSelection(object $bridge, int $hCombo): string
{
$idx = (int) $bridge->callWin32('user32.dll', 'SendMessageA', array($hCombo, self::CB_GETCURSEL, 0, 0));
if ($idx < 0) {
return '';
}
$bufPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array(1024));
$bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($bufPtr, 1024));
$len = (int) $bridge->callWin32('user32.dll', 'SendMessageA', array($hCombo, self::CB_GETLBTEXT, $idx, $bufPtr));
$txt = ($len > 0) ? self::readAsciiBuffer($bridge, $bufPtr, $len) : '';
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($bufPtr));
return $txt;
}
private static function readWv2StringA(object $bridge, string $fnA, int $hView): string
{
$cap    = 4096;
$bufPtr = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_Alloc', array($cap));
$bridge->callRedist('avis_dll.dll', 'AvisDll_ZeroMem', array($bufPtr, $cap));
$rc  = (int) $bridge->callRedist('avis_wv2.dll', $fnA, array($hView, $bufPtr, $cap));
$out = ($rc !== 0) ? self::readAsciiBuffer($bridge, $bufPtr, $cap) : '';
$bridge->callRedist('avis_dll.dll', 'AvisDll_FreeMem', array($bufPtr));
return $out;
}
private static function readAsciiBuffer(object $bridge, int $bufPtr, int $maxBytes): string
{
$out = '';
for ($i = 0; $i < $maxBytes; $i += 4) {
$word = (int) $bridge->callRedist('avis_dll.dll', 'AvisDll_ReadI32', array($bufPtr, $i));
for ($b = 0; $b < 4 && ($i + $b) < $maxBytes; $b++) {
$byte = ($word >> ($b * 8)) & 0xFF;
if ($byte === 0) {
return $out;
}
$out .= chr($byte);
}
}
return $out;
}
private static function createChildCtrl(
object $bridge,
int $hwndParent,
string $class,
string $text,
int $x,
int $y,
int $w,
int $h,
int $id,
int $style,
int $hFont
): int {
$hwnd = (int) $bridge->callWin32('user32.dll', 'CreateWindowExA', array(
0,
$class,
$text,
$style,
$x,
$y,
$w,
$h,
$hwndParent,
$id,
0,
0,
));
if ($hwnd !== 0 && $hFont !== 0) {
$bridge->callWin32('user32.dll', 'SendMessageA', array($hwnd, self::WM_SETFONT, $hFont, 1));
}
if ($hwnd !== 0 && class_exists('CvbDarkTheme')) {
CvbDarkTheme::applyDarkExplorerTheme($bridge, $hwnd);
}
return $hwnd;
}
}