<?php
// C:\Mercwar-AI\CVBPHP\v1.4\IDE\mods\AvisDosBox.php

function avis_dos_hdr_const(object $DLL, string $name, int $fallback): int
{
    $out = $DLL->cbord->new('intptr_t');
    return $DLL->cbord->CbordGetConst($name, FFI::addr($out)) ? (int)$out->cdata : $fallback;
}

function avis_dos_box_create(object $DLL, string $alias = 'dos_box', int $cdataPort = 9150, string $title = 'AVIS DOS Console Box', int $x = 200, int $y = 120, int $w = 720, int $h = 460): object
{
    $u32     = $DLL->u32;
    $hInst   = ($DLL->call)('GetModuleHandleA', '0');
    $hUser32 = ($DLL->call)('GetModuleHandleA', '"user32.dll"');
    $pDef    = ($DLL->call)('GetProcAddress', "{$hUser32}, \"DefWindowProcA\"");
    $hFont   = ($DLL->call)('GetStockObject', '17'); // DEFAULT_GUI_FONT
    $clsName = 'AVIS_DOS_CONSOLE_WND';

    // Resolve Win32 constants from windows_hdr.dll
    $csRedraw   = avis_dos_hdr_const($DLL, 'CS_HREDRAW', 0x0002) | avis_dos_hdr_const($DLL, 'CS_VREDRAW', 0x0001);
    $wsMain     = avis_dos_hdr_const($DLL, 'WS_OVERLAPPEDWINDOW', 0x00CF0000) | avis_dos_hdr_const($DLL, 'WS_VISIBLE', 0x10000000);
    $wsChild    = avis_dos_hdr_const($DLL, 'WS_CHILD', 0x40000000) | avis_dos_hdr_const($DLL, 'WS_VISIBLE', 0x10000000);
    $wsVScroll  = avis_dos_hdr_const($DLL, 'WS_VSCROLL', 0x00200000);
    $exClient   = avis_dos_hdr_const($DLL, 'WS_EX_CLIENTEDGE', 0x00000200);
    $esMulti    = avis_dos_hdr_const($DLL, 'ES_MULTILINE', 0x0004) | avis_dos_hdr_const($DLL, 'ES_AUTOVSCROLL', 0x0040) | avis_dos_hdr_const($DLL, 'ES_READONLY', 0x0800);
    $esInput    = avis_dos_hdr_const($DLL, 'ES_AUTOHSCROLL', 0x0080);
    $bsPush     = avis_dos_hdr_const($DLL, 'BS_PUSHBUTTON', 0x0000);
    $wmSetFont  = avis_dos_hdr_const($DLL, 'WM_SETFONT', 0x0030);
    $swShow     = avis_dos_hdr_const($DLL, 'SW_SHOW', 5);

    if (empty($DLL->vars['dos_cls_registered'])) {
        $clsBuf = FFI::new('char[' . (strlen($clsName) + 1) . ']');
        FFI::memcpy($clsBuf, $clsName . "\0", strlen($clsName) + 1);
        $DLL->vars['dos_cls_buf'] = $clsBuf;

        $wcx = $u32->new('WNDCLASSEXA');
        $wcx->cbSize        = FFI::sizeof($wcx);
        $wcx->style         = $csRedraw;
        $wcx->lpfnWndProc   = $u32->cast('void*', $pDef);
        $wcx->hInstance     = $u32->cast('HINSTANCE', $hInst);
        $wcx->hCursor       = $u32->LoadCursorA(null, 32512);
        $wcx->hbrBackground = $u32->cast('HBRUSH', 6);
        $wcx->lpszClassName = FFI::addr($clsBuf[0]);
        $DLL->vars['dos_wcx'] = $wcx;

        $u32->RegisterClassExA(FFI::addr($wcx));
        $DLL->vars['dos_cls_registered'] = true;
    }

    $hInstPtr = $u32->cast('HINSTANCE', $hInst);
    $winTitle = "{$title} [{$alias}:{$cdataPort}] - {$DLL->workDir}";

    $hwndMain = $u32->CreateWindowExA(0, $clsName, $winTitle, $wsMain, $x, $y, $w, $h, null, null, $hInstPtr, null);
    $hwndOut  = $u32->CreateWindowExA($exClient, 'EDIT', '', $wsChild | $wsVScroll | $esMulti, 8, 8, $w - 32, $h - 86, $hwndMain, $u32->cast('HMENU', 5001), $hInstPtr, null);
    $hwndIn   = $u32->CreateWindowExA($exClient, 'EDIT', '', $wsChild | $esInput, 8, $h - 70, $w - 116, 24, $hwndMain, $u32->cast('HMENU', 5002), $hInstPtr, null);
    $hwndRun  = $u32->CreateWindowExA(0, 'BUTTON', 'Exec', $wsChild | $bsPush, $w - 100, $h - 70, 84, 24, $hwndMain, $u32->cast('HMENU', 5003), $hInstPtr, null);

    $u32->SendMessageA($hwndOut, $wmSetFont, $hFont, 1);
    $u32->SendMessageA($hwndIn,  $wmSetFont, $hFont, 1);
    $u32->SendMessageA($hwndRun, $wmSetFont, $hFont, 1);

    $u32->ShowWindow($hwndMain, $swShow);
    $u32->UpdateWindow($hwndMain);

    $mainAddr = (int)$u32->cast('intptr_t', $hwndMain)->cdata;
    $outAddr  = (int)$u32->cast('intptr_t', $hwndOut)->cdata;
    $inAddr   = (int)$u32->cast('intptr_t', $hwndIn)->cdata;
    $runAddr  = (int)$u32->cast('intptr_t', $hwndRun)->cdata;

    $box = new stdClass();
    $box->alias     = $alias;
    $box->cdataPort = $cdataPort;
    $box->hwndMain  = $mainAddr;
    $box->hwndOut   = $outAddr;
    $box->hwndIn    = $inAddr;
    $box->hwndRun   = $runAddr;
    $box->logText   = '';

    if (!empty($DLL->tracker)) {
        avis_tracker_store_int64($DLL, FG_NS_WINS, $DLL->tracker->nextSlotId++, 'DOS_BOX_HWND_' . $alias, $mainAddr, "Port={$cdataPort}");
        avis_tracker_store_int64($DLL, FG_NS_WINS, $DLL->tracker->nextSlotId++, 'DOS_BOX_PORT_' . $alias, $cdataPort, "Alias={$alias}");
    }

    $DLL->dosBox[$alias] = $box;

    $banner = "AVIS DOS Console Ready | WorkDir: {$DLL->workDir} | CDataPort: {$cdataPort}\r\n"
            . "Session: {$DLL->dosSession} | RootLinked: {$DLL->tracker->rootLinked}\r\n"
            . str_repeat('-', 72) . "\r\n";
    avis_dos_box_append($DLL, $box, $banner);

    return $box;
}

function avis_dos_box_append(object $DLL, object $box, string $text): void
{
    $box->logText .= $text;
    $wmSetText    = avis_dos_hdr_const($DLL, 'WM_SETTEXT', 0x000C);
    $emLineScroll = avis_dos_hdr_const($DLL, 'EM_LINESCROLL', 0x00B6);

    $bytes = strlen($box->logText) + 1;
    $buf   = FFI::new("char[{$bytes}]");
    FFI::memcpy($buf, $box->logText . "\0", $bytes);
    $DLL->vars['dos_box_text'] = $buf;
    $ptr = (int)$DLL->cbord->cast('intptr_t', FFI::addr($buf[0]))->cdata;

    $hOut = $DLL->u32->cast('HWND', $box->hwndOut);
    $DLL->u32->SendMessageA($hOut, $wmSetText, 0, $ptr);
    $DLL->u32->SendMessageA($hOut, $emLineScroll, 0, 9999);
}

function avis_dos_box_exec(object $DLL, object $box, string $cmd): string
{
    avis_dos_box_append($DLL, $box, "\r\n> {$cmd}\r\n");
    $out = avis_dos_pipe_exec($DLL, $cmd);
    $clean = trim($out) !== '' ? $out : "(done)\r\n";
    avis_dos_box_append($DLL, $box, $clean . "\r\n");
    return $out;
}

function avis_dos_box_pump(object $DLL, object $box): void
{
    $u32        = $DLL->u32;
    $hMain      = $u32->cast('HWND', $box->hwndMain);
    $hIn        = $u32->cast('HWND', $box->hwndIn);
    $hRun       = $u32->cast('HWND', $box->hwndRun);
    $msg        = $u32->new('MSG');
    $pmRemove   = avis_dos_hdr_const($DLL, 'PM_REMOVE', 1);
    $bmGetState = avis_dos_hdr_const($DLL, 'BM_GETSTATE', 0x00F2);
    $wmGetText  = avis_dos_hdr_const($DLL, 'WM_GETTEXT', 0x000D);
    $wmSetText  = avis_dos_hdr_const($DLL, 'WM_SETTEXT', 0x000C);

    $inBuf = FFI::new('char[1024]');
    $DLL->vars['dos_box_in'] = $inBuf;
    $inPtr = (int)$DLL->cbord->cast('intptr_t', FFI::addr($inBuf[0]))->cdata;

    $emptyBuf = FFI::new('char[2]');
    $emptyBuf[0] = "\0";
    $DLL->vars['dos_box_empty'] = $emptyBuf;
    $emptyPtr = (int)$DLL->cbord->cast('intptr_t', FFI::addr($emptyBuf[0]))->cdata;

    while ($box->hwndMain !== 0 && $u32->IsWindow($hMain) !== 0) {
        while ($u32->PeekMessageA(FFI::addr($msg), null, 0, 0, $pmRemove) !== 0) {
            $u32->TranslateMessage(FFI::addr($msg));
            $u32->DispatchMessageA(FFI::addr($msg));
        }

        // Check if Run/Exec button is clicked (BST_PUSHED = 0x0004)
        $state = (int)$u32->SendMessageA($hRun, $bmGetState, 0, 0);
        if (($state & 0x0004) !== 0) {
            FFI::memset($inBuf, 0, 1024);
            $len = (int)$u32->SendMessageA($hIn, $wmGetText, 1023, $inPtr);
            if ($len > 0) {
                $cmd = FFI::string($inBuf, $len);
                $u32->SendMessageA($hIn, $wmSetText, 0, $emptyPtr);
                avis_dos_box_exec($DLL, $box, $cmd);
            }
            ($DLL->call)('Sleep', '120');
        }

        ($DLL->call)('Sleep', '15');
    }
}
