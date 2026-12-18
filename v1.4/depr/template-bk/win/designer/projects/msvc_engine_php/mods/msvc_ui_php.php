<?php
class MsvcUiOps {
    public static int $hSciEdit = 0;
    public static int $hSciLog = 0;
    public static int $lastNode = 0;
    public static string $mode = 'EXE';
    public static array $flags = array('/O2' => true, '/W3' => true, '/MD' => true);
    public static array $libs = array('user32.lib' => true, 'gdi32.lib' => true, 'comctl32.lib' => false, 'comdlg32.lib' => false);
    public static function tree(): FFI {
        return MsvcBridge::dll('avis_tree.dll', "
        void AvisTree_Clear(void* hTree);
        void* AvisTree_AddNodeW(void* hTree, void* hParentItem, const uint16_t* wLabel, const uint16_t* wTagPath, int isFolder);
        void AvisTree_Expand(void* hTree, void* hItem, int expand);
        void* AvisTree_GetSelectedItem(void* hTree);
        int AvisTree_IsItemFolder(void* hTree, void* hItem);
        int AvisTree_GetItemTagW(void* hTree, void* hItem, uint16_t* outTagBuf, int maxChars);
        ");
    }
    public static function rich(): FFI {
        return MsvcBridge::dll('avis_rich.dll', "
        int AvisRich_IsReady(void);
        void* AvisRich_CreateW(void* parentHwnd, int controlId, int x, int y, int width, int height, const uint16_t* wLexerName);
        int AvisRich_SetLexerW(void* hSci, const uint16_t* wLexerName);
        int AvisRich_ApplyDarkTheme(void* hSci, int fontSizePt, int showLineNumbers);
        int AvisRich_SetTextW(void* hSci, const uint16_t* wText);
        int AvisRich_AppendTextW(void* hSci, const uint16_t* wText);
        int AvisRich_GetTextW(void* hSci, uint16_t* outBuf, int maxChars);
        int AvisRich_SetReadOnly(void* hSci, int readOnly);
        ");
    }
    public static function mountEditors(AvisFormContext $DLL): void {
        $r = self::rich();
        if ($r->AvisRich_IsReady() === 0) return;
        $hwnd = (int)($DLL->win->hwnd ?? 0);
        if ($hwnd <= 0) return;
        foreach (array('txtEditor', 'txtLog') as $k) {
            $h = (int)($DLL->handles[$k] ?? 0);
            if ($h > 0) $DLL->exec("ShowWindow($h, 0)");
        }
        $pWin = $r->cast('void*', $hwnd);
        $wCpp = MsvcBridge::wStr($r, 'cpp');
        $pEd = $r->AvisRich_CreateW($pWin, 3001, 294, 100, 816, 390, $wCpp);
        self::$hSciEdit = (int)$r->cast('intptr_t', $pEd)->cdata;
        if (self::$hSciEdit > 0) $r->AvisRich_ApplyDarkTheme($pEd, 11, 1);
        $wNull = MsvcBridge::wStr($r, 'null');
        $pLog = $r->AvisRich_CreateW($pWin, 3002, 14, 520, 1096, 140, $wNull);
        self::$hSciLog = (int)$r->cast('intptr_t', $pLog)->cdata;
        if (self::$hSciLog > 0) {
            $r->AvisRich_ApplyDarkTheme($pLog, 10, 0);
            $r->AvisRich_SetReadOnly($pLog, 1);
        }
    }
    public static function setEditor(AvisFormContext $DLL, string $text, string $lexer = 'cpp'): void {
        $norm = str_replace(array("\r\n", "\r", "\n"), "\r\n", $text);
        if (self::$hSciEdit > 0) {
            $r = self::rich();
            $pEd = $r->cast('void*', self::$hSciEdit);
            $r->AvisRich_SetLexerW($pEd, MsvcBridge::wStr($r, $lexer));
            $r->AvisRich_SetTextW($pEd, MsvcBridge::wStr($r, $norm));
        }
        else {
            $DLL->setText('txtEditor', $norm);
        }
    }
    public static function getEditor(AvisFormContext $DLL): string {
        if (self::$hSciEdit > 0) {
            $r = self::rich();
            $buf = $r->new('uint16_t[65536]');
            $r->AvisRich_GetTextW($r->cast('void*', self::$hSciEdit), $buf, 65536);
            return MsvcBridge::fromW($buf, 65536);
        }
        return $DLL->getText('txtEditor');
    }
    public static function setLog(AvisFormContext $DLL, string $text, bool $append = false): void {
        $norm = str_replace(array("\r\n", "\r", "\n"), "\r\n", $text);
        if (self::$hSciLog > 0) {
            $r = self::rich();
            $pLog = $r->cast('void*', self::$hSciLog);
            $r->AvisRich_SetReadOnly($pLog, 0);
            if ($append) {
                $r->AvisRich_AppendTextW($pLog, MsvcBridge::wStr($r, "\r\n" . $norm));
            }
            else {
                $r->AvisRich_SetTextW($pLog, MsvcBridge::wStr($r, $norm));
            }
            $r->AvisRich_SetReadOnly($pLog, 1);
        }
        else {
            $DLL->setText('txtLog', $norm);
        }
    }
    public static function refreshTree(AvisFormContext $DLL, string $dir, string $activeFile): void {
        $hInt = (int)($DLL->handles['treeMsvc'] ?? 0);
        if ($hInt <= 0) return;
        $t = self::tree();
        $hT = $t->cast('void*', $hInt);
        $nil = $t->cast('void*', 0);
        $t->AvisTree_Clear($hT);
        self::$lastNode = 0;
        $hFiles = $t->AvisTree_AddNodeW($hT, $nil, MsvcBridge::wStr($t, 'Project Files'), MsvcBridge::wStr($t, ''), 1);
        foreach (array('C/C++ (*.c,*.cpp)' => array('*.c', '*.cpp'), 'Headers (*.h)' => array('*.h'), 'Resources (*.rc)' => array('*.rc'), 'Objects (*.obj,*.res,*.lib)' => array('*.obj', '*.res', '*.lib')) as $lbl => $pats) {
            $hG = $t->AvisTree_AddNodeW($hT, $hFiles, MsvcBridge::wStr($t, $lbl), MsvcBridge::wStr($t, ''), 1);
            foreach ($pats as $p) {
                foreach (glob($dir . '\\' . $p) ?: array() as $f) {
                    $real = realpath($f) ?: $f;
                    $mark = ($activeFile !== '' && strcasecmp($real, $activeFile) === 0) ? ' *' : '';
                    $t->AvisTree_AddNodeW($hT, $hG, MsvcBridge::wStr($t, basename($real) . $mark), MsvcBridge::wStr($t, 'FILE:' . $real), 0);
                }
            }
            $t->AvisTree_Expand($hT, $hG, 1);
        }
        $t->AvisTree_Expand($hT, $hFiles, 1);
        $hMode = $t->AvisTree_AddNodeW($hT, $nil, MsvcBridge::wStr($t, 'Target [' . self::$mode . ']'), MsvcBridge::wStr($t, ''), 1);
        foreach (array('EXE' => 'cl.exe (.exe)', 'DLL' => 'cl.exe /LD (.dll)', 'LIB' => 'lib.exe (.lib)', 'OBJ' => 'cl.exe /c (.obj)', 'RC' => 'rc.exe (.res)') as $k => $v) {
            $t->AvisTree_AddNodeW($hT, $hMode, MsvcBridge::wStr($t, (self::$mode === $k ? '[X] ' : '[ ] ') . $v), MsvcBridge::wStr($t, 'MODE:' . $k), 0);
        }
        $t->AvisTree_Expand($hT, $hMode, 1);
        $hOps = $t->AvisTree_AddNodeW($hT, $nil, MsvcBridge::wStr($t, 'Compiler Flags'), MsvcBridge::wStr($t, ''), 1);
        foreach (array('/O2', '/O1', '/Od', '/MD', '/MT', '/W3', '/W4', '/Zi', '/D_CONSOLE') as $fl) {
            $t->AvisTree_AddNodeW($hT, $hOps, MsvcBridge::wStr($t, (!empty(self::$flags[$fl]) ? '[X] ' : '[ ] ') . $fl), MsvcBridge::wStr($t, 'FLAG:' . $fl), 0);
        }
        $t->AvisTree_Expand($hT, $hOps, 1);
        $hLibs = $t->AvisTree_AddNodeW($hT, $nil, MsvcBridge::wStr($t, 'Linker Libs'), MsvcBridge::wStr($t, ''), 1);
        foreach (self::$libs as $lb => $on) {
            $t->AvisTree_AddNodeW($hT, $hLibs, MsvcBridge::wStr($t, ($on ? '[X] ' : '[ ] ') . $lb), MsvcBridge::wStr($t, 'LIB:' . $lb), 0);
        }
        $t->AvisTree_Expand($hT, $hLibs, 1);
    }
    public static function pollTag(AvisFormContext $DLL): string {
        $hInt = (int)($DLL->handles['treeMsvc'] ?? 0);
        if ($hInt <= 0) return '';
        $t = self::tree();
        $hT = $t->cast('void*', $hInt);
        $hIt = $t->AvisTree_GetSelectedItem($hT);
        $id = (int)$t->cast('intptr_t', $hIt)->cdata;
        if ($id <= 0 || $id === self::$lastNode) return '';
        self::$lastNode = $id;
        if ($t->AvisTree_IsItemFolder($hT, $hIt) !== 0) return '';
        $buf = $t->new('uint16_t[520]');
        return ($t->AvisTree_GetItemTagW($hT, $hIt, $buf, 520) > 0) ? trim(MsvcBridge::fromW($buf, 520)) : '';
    }
    public static function command(AvisFormContext $DLL, string $dir, string $active): string {
        $fl = implode(' ', array_keys(array_filter(self::$flags)));
        $lb = implode(' ', array_keys(array_filter(self::$libs)));
        $base = pathinfo($active !== '' ? $active : 'app.c', PATHINFO_FILENAME);
        $srcs = array();
        foreach (array('*.c', '*.cpp') as $p) {
            foreach (glob($dir . '\\' . $p) ?: array() as $f) $srcs[] = '"' . basename($f) . '"';
        }
        $all = !empty($srcs) ? implode(' ', $srcs) : '"main.c"';
        if (self::$mode === 'OBJ') {
            $src = $active !== '' ? basename($active) : 'main.c';
            $DLL->setText('txtOutExe', MsvcBridge::path($dir, $base . '.obj'));
            return "cl.exe /nologo /c {$fl
        }
        \"{$src
    }
    \" /Fo:\"{$base
}

.obj\"";
}

if (self::$mode === 'RC') {
    $rc = ($active !== '' && str_ends_with(strtolower($active), '.rc')) ? basename($active) : "{$base
}

.rc";
$DLL->setText('txtOutExe', MsvcBridge::path($dir, $base . '.res'));
return "rc.exe /nologo /fo \"{$base
}

.res\" \"{$rc
}

\"";
}

if (self::$mode === 'LIB') {
    $DLL->setText('txtOutExe', MsvcBridge::path($dir, $base . '.lib'));
    return "cl.exe /nologo /c {$fl
}

{$all
}

&& lib.exe /nologo *.obj /OUT:\"{$base
}

.lib\"";
}

if (self::$mode === 'DLL') {
    $DLL->setText('txtOutExe', MsvcBridge::path($dir, $base . '.dll'));
    return "cl.exe /nologo /LD {$fl
}

{$all
}

{$lb
}

/Fe:\"{$base
}

.dll\"";
}

$DLL->setText('txtOutExe', MsvcBridge::path($dir, 'app.exe'));
return "cl.exe /nologo {$fl
}

{$all
}

{$lb
}

/Fe:\"app.exe\"";
}

}
