<?php
// C:\Mercwar-AI\CVBPHP\v1.4\IDE\ide.code.php

function avis_hdr_val(object $DLL, string $name, int $fallback): int
{
    $out = $DLL->cbord->new('intptr_t');
    return $DLL->cbord->CbordGetConst($name, FFI::addr($out)) ? (int)$out->cdata : $fallback;
}

function avis_hwnd_int(FFI $u32, $hwnd): int
{
    if ($hwnd === null) return 0;
    $slot    = $u32->new('void*[1]');
    $slot[0] = $hwnd;
    return (int)$u32->cast('intptr_t*', FFI::addr($slot[0]))[0];
}

// 1. Create the Win32 window in PHP
$u32     = $DLL->u32;
$hInst   = ($DLL->call)('GetModuleHandleA', '0');
$hUser32 = ($DLL->call)('GetModuleHandleA', '"user32.dll"');
$pDef    = ($DLL->call)('GetProcAddress', "{$hUser32}, \"DefWindowProcA\"");
$hFont   = ($DLL->call)('GetStockObject', '17');
$clsName = 'AVIS_PHP_CONSOLE_HOST';

$clsBuf = $u32->new('char[' . (strlen($clsName) + 1) . ']');
FFI::memcpy($clsBuf, $clsName . "\0", strlen($clsName) + 1);
$DLL->vars['php_con_cls'] = $clsBuf;

$wcx = $u32->new('WNDCLASSEXA');
$wcx->cbSize        = FFI::sizeof($wcx);
$wcx->style         = avis_hdr_val($DLL, 'CS_HREDRAW', 2) | avis_hdr_val($DLL, 'CS_VREDRAW', 1);
$wcx->lpfnWndProc   = $u32->cast('void*', $pDef);
$wcx->hInstance     = $u32->cast('HINSTANCE', $hInst);
$wcx->hCursor       = $u32->LoadCursorA(null, 32512);
$wcx->hbrBackground = $u32->cast('HBRUSH', 6);
$wcx->lpszClassName = FFI::addr($clsBuf[0]);
$DLL->vars['php_con_wcx'] = $wcx;
$u32->RegisterClassExA(FFI::addr($wcx));

$cfg      = $DLL->params->cdata;
$hInstPtr = $u32->cast('HINSTANCE', $hInst);
$wsMain   = avis_hdr_val($DLL, 'WS_OVERLAPPEDWINDOW', 0x00CF0000) | avis_hdr_val($DLL, 'WS_VISIBLE', 0x10000000);
$wsChild  = avis_hdr_val($DLL, 'WS_CHILD', 0x40000000) | avis_hdr_val($DLL, 'WS_VISIBLE', 0x10000000);
$esLog    = avis_hdr_val($DLL, 'WS_VSCROLL', 0x00200000) | avis_hdr_val($DLL, 'ES_MULTILINE', 0x0004) | avis_hdr_val($DLL, 'ES_AUTOVSCROLL', 0x0040) | avis_hdr_val($DLL, 'ES_READONLY', 0x0800);

$hwndMain = $u32->CreateWindowExA(0, $clsName, "AVIS Kernel Console Host [CData:{$cfg->port}]", $wsMain, $cfg->x, $cfg->y, 740, 480, null, null, $hInstPtr, null);
$hwndLog  = $u32->CreateWindowExA(0x200, 'EDIT', '', $wsChild | $esLog, 8, 8, 708, 394, $hwndMain, $u32->cast('HMENU', 6001), $hInstPtr, null);
$hwndIn   = $u32->CreateWindowExA(0x200, 'EDIT', '', $wsChild | 0x0080, 8, 410, 620, 24, $hwndMain, $u32->cast('HMENU', 6002), $hInstPtr, null);
$hwndBtn  = $u32->CreateWindowExA(0, 'BUTTON', 'Send', $wsChild, 636, 410, 80, 24, $hwndMain, $u32->cast('HMENU', 6003), $hInstPtr, null);

$u32->SendMessageA($hwndLog, 0x0030, $hFont, 1);
$u32->SendMessageA($hwndIn,  0x0030, $hFont, 1);
$u32->SendMessageA($hwndBtn, 0x0030, $hFont, 1);
$u32->ShowWindow($hwndMain, 5);
$u32->UpdateWindow($hwndMain);

$mainAddr = avis_hwnd_int($u32, $hwndMain);

// 2. Start true Windows kernel cmd.exe backend & attach it to our PHP window + CData port
($DLL->call)('AvisCon_InitKernelConsole', '0');
($DLL->call)('AvisCon_StartCmdSession', '"' . addslashes($DLL->workDir) . '"');
($DLL->call)('AvisCon_AttachToWindow', "{$mainAddr}, {$cfg->port}");

$cmdPid = ($DLL->call)('AvisCon_GetCmdPid');
avis_tracker_store_int64($DLL, FG_NS_WINS, $DLL->tracker->nextSlotId++, 'PHP_CON_HWND', $mainAddr, "CDataPort={$cfg->port}");
avis_tracker_store_int64($DLL, FG_NS_KERN, $DLL->tracker->nextSlotId++, 'KERNEL_CMD_PID', $cmdPid, "WorkDir={$DLL->workDir}");

// Send initial command into real cmd.exe stdin
($DLL->call)('AvisCon_WriteCmdA', '"ver && dir /b"');

// 3. Pump PHP window messages & receive WM_AVIS_CONSOLE_CDATA (WM_APP + 0x55 = 0x8055) from cmd.exe pipe
$wmCData = 0x8055;
$logText = "Attached to Windows Kernel cmd.exe (PID={$cmdPid}) on CDataPort={$cfg->port}\r\n" . str_repeat('-', 70) . "\r\n";
$msg     = $u32->new('MSG');

while ($mainAddr !== 0 && $u32->IsWindow($hwndMain) !== 0) {
    while ($u32->PeekMessageA(FFI::addr($msg), null, 0, 0, 1) !== 0) {
        if ((int)$msg->message === $wmCData) {
            $len   = (int)$msg->wParam;
            $pHeap = (int)$msg->lParam;
            if ($len > 0 && $pHeap !== 0) {
                $chunkBuf = $u32->new("char[{$len}]");
                $dstSlot  = $u32->new('void*[1]');
                $dstSlot[0] = FFI::addr($chunkBuf[0]);
                $dstAddr  = (int)$u32->cast('intptr_t*', FFI::addr($dstSlot[0]))[0];

                ($DLL->call)('RtlMoveMemory', "{$dstAddr}, {$pHeap}, {$len}");
                ($DLL->call)('HeapFree', ($DLL->call)('GetProcessHeap') . ", 0, {$pHeap}");

                $logText .= FFI::string($chunkBuf, $len);
                $outBytes = strlen($logText) + 1;
                $outBuf   = $u32->new("char[{$outBytes}]");
                FFI::memcpy($outBuf, $logText . "\0", $outBytes);
                $outSlot    = $u32->new('void*[1]');
                $outSlot[0] = FFI::addr($outBuf[0]);
                $outAddr    = (int)$u32->cast('intptr_t*', FFI::addr($outSlot[0]))[0];

                $u32->SendMessageA($hwndLog, 0x000C, 0, $outAddr); // WM_SETTEXT
                $u32->SendMessageA($hwndLog, 0x00B6, 0, 9999);     // EM_LINESCROLL
            }
            continue;
        }
        $u32->TranslateMessage(FFI::addr($msg));
        $u32->DispatchMessageA(FFI::addr($msg));
    }

    // Check Send button click
    if (((int)$u32->SendMessageA($hwndBtn, 0x00F2, 0, 0) & 0x0004) !== 0) {
        $inBuf     = $u32->new('char[1024]');
        $inSlot    = $u32->new('void*[1]');
        $inSlot[0] = FFI::addr($inBuf[0]);
        $inAddr    = (int)$u32->cast('intptr_t*', FFI::addr($inSlot[0]))[0];

        $len = (int)$u32->SendMessageA($hwndIn, 0x000D, 1023, $inAddr);
        if ($len > 0) {
            $cmd = FFI::string($inBuf, $len);
            $emptyBuf     = $u32->new('char[2]');
            $emptyBuf[0]  = "\0";
            $emptySlot    = $u32->new('void*[1]');
            $emptySlot[0] = FFI::addr($emptyBuf[0]);
            $emptyAddr    = (int)$u32->cast('intptr_t*', FFI::addr($emptySlot[0]))[0];

            $u32->SendMessageA($hwndIn, 0x000C, 0, $emptyAddr);
            ($DLL->call)('AvisCon_WriteCmdA', '"' . addslashes($cmd) . '"');
        }
        ($DLL->call)('Sleep', '120');
    }

    ($DLL->call)('Sleep', '15');
}

($DLL->call)('AvisCon_Shutdown');
