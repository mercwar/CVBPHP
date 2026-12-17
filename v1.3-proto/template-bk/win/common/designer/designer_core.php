<?php
class AvisDesignerCore {
    public AvisWindowRunner $win;
    public AvisControlsRunner $ctrls;

    public ?FFI $rootFfi = null;
    public ?FFI $trackFfi = null;
    public ?FFI $fioFfi = null;
    public ?FFI $regFfi = null;
    public ?FFI $jsonFfi = null;

    private const HKCU    = 0x80000001;
    private const REG_KEY = 'Software\\CVBPHP\\Studio';

    public int $nextCtrlId = 1001;
    public int $selectedId = 0;
    public array $controlIds = [];
    public array $localShadow = [];
    public string $projectDir = '';
    public string $formName = 'UntitledForm';

    public int $canvasX = 186;
    public int $canvasY = 53;
    public int $canvasW = 560;
    public int $canvasH = 513;
    public int $hUiFont = 0;

    private array $widePool = [];
    private int $wideIdx = 0;

    public function __construct(AvisWindowRunner $win, AvisControlsRunner $ctrls) {
        $this->win   = $win;
        $this->ctrls = $ctrls;
    }

    public function initLibs(array $step): void {
        $extDir = realpath(__DIR__ . '\..\..\..\..\ext') ?: '';

        if (file_exists($extDir . '\avis_root.dll')) {
            $this->rootFfi = FFI::cdef("
                int AvisRoot_GetWorkDirW(uint16_t* outBuf, int maxChars);
                int AvisRoot_MakePathW(const uint16_t* wBase, const uint16_t* wSub, uint16_t* outBuf, int maxChars);
                int AvisRoot_EnsureDirW(const uint16_t* wDirPath);
                int AvisRoot_Utf8ToWide(const char* utf8, uint16_t* outWide, int maxChars);
                int AvisRoot_WideToUtf8(const uint16_t* wide, char* outUtf8, int maxBytes);
            ", $extDir . '\avis_root.dll');
        }

        if (file_exists($extDir . '\avis_tracker.dll')) {
            $this->trackFfi = FFI::cdef("
                int      InitTrackerEngine(void);
                void     ShutdownTrackerEngine(void);
                int      AvisTrack_IsRootLinked(void);
                uint64_t _FG_LetEx(int ns, uint64_t id, size_t size);
                void*    _FG_GetEx(int ns, uint64_t id);
                void     _FG_SetEx(int ns, uint64_t id, void* src, size_t size);
                int      _FG_DelEx(int ns, uint64_t id);
            ", $extDir . '\avis_tracker.dll');
            $this->trackFfi->InitTrackerEngine();
        }

        if (file_exists($extDir . '\avis_fio.dll')) {
            $this->fioFfi = FFI::cdef("
                char* AvisFio_ReadAllUtf8W(const uint16_t* wFilePath, uint32_t* outBytes);
                void  AvisFio_FreeBuffer(void* ptr);
                int   AvisFio_WriteAllUtf8W(const uint16_t* wFilePath, const char* utf8Data, uint32_t byteLen);
                int   AvisFio_FileExistsW(const uint16_t* wFilePath);
            ", $extDir . '\avis_fio.dll');
        }

        $regDll = ($extDir !== '' && file_exists($extDir . '\avis_reg.dll')) ? ($extDir . '\avis_reg.dll') : 'avis_reg.dll';
        if (file_exists($regDll) || $this->win->ffi->CbordExec('GetModuleHandleA("avis_reg.dll")') != 0) {
            $this->regFfi = FFI::cdef("
                int AvisReg_WriteStrW(uint64_t hRootKey, const uint16_t* wSubKey, const uint16_t* wValueName, const uint16_t* wData);
                int AvisReg_WriteDwordW(uint64_t hRootKey, const uint16_t* wSubKey, const uint16_t* wValueName, uint32_t dwData);
                int AvisReg_ReadStrW(uint64_t hRootKey, const uint16_t* wSubKey, const uint16_t* wValueName, uint16_t* outBuf, int maxChars);
            ", $regDll);
        }

        $jsonDll = ($extDir !== '' && file_exists($extDir . '\avis_json.dll')) ? ($extDir . '\avis_json.dll') : 'avis_json.dll';
        if (file_exists($jsonDll) || $this->win->ffi->CbordExec('GetModuleHandleA("avis_json.dll")') != 0) {
            $this->jsonFfi = FFI::cdef("
                int      AvisJson_IsReady(void);
                intptr_t AvisJson_ParseFileW(const uint16_t* pathW);
                void     AvisJson_Free(intptr_t doc);
            ", $jsonDll);
        }

        $this->projectDir = $step['projectsDir'] ?? (__DIR__ . '\..\..\designer\projects');
        if (!is_dir($this->projectDir)) mkdir($this->projectDir, 0777, true);
        if ($this->rootFfi !== null) $this->rootFfi->AvisRoot_EnsureDirW($this->toWide($this->projectDir));

        $this->canvasX = (int)($step['canvasX'] ?? 186);
        $this->canvasY = (int)($step['canvasY'] ?? 53);
        $this->canvasW = (int)($step['canvasW'] ?? 560);
        $this->canvasH = (int)($step['canvasH'] ?? 513);

        $this->applyStudioFont();
    }

    public function toWide(string $utf8): FFI\CData {
        $u16  = function_exists('mb_convert_encoding')
            ? mb_convert_encoding($utf8 . "\0", 'UTF-16LE', 'UTF-8')
            : iconv('UTF-8', 'UTF-16LE//IGNORE', $utf8 . "\0");
        $ints = array_values(unpack('v*', $u16));
        $cnt  = count($ints);
        $buf  = $this->win->ffi->new("uint16_t[$cnt]");
        for ($i = 0; $i < $cnt; $i++) {
            $buf[$i] = $ints[$i];
        }
        $this->widePool[$this->wideIdx] = $buf;
        $this->wideIdx = ($this->wideIdx + 1) & 31;
        return $buf;
    }

    public function regSet(string $name, string $value): void {
        if ($this->regFfi === null) return;
        $this->regFfi->AvisReg_WriteStrW(self::HKCU, $this->toWide(self::REG_KEY), $this->toWide($name), $this->toWide($value));
    }

    public function regGet(string $name, string $default = ''): string {
        if ($this->regFfi === null) return $default;
        $buf = $this->regFfi->new('uint16_t[520]');
        $len = $this->regFfi->AvisReg_ReadStrW(self::HKCU, $this->toWide(self::REG_KEY), $this->toWide($name), $buf, 520);
        if ($len <= 0) return $default;

        $bytes = '';
        for ($i = 0; $i < 520; $i++) {
            if ($buf[$i] === 0) break;
            $bytes .= pack('v', $buf[$i]);
        }
        $val = iconv('UTF-16LE', 'UTF-8', $bytes);
        return ($val !== false && $val !== '') ? $val : $default;
    }

    public function applyStudioFont(): void {
        $this->hUiFont = (int)$this->win->ffi->CbordExec('CreateFontA(-15, 0, 0, 0, 400, 0, 0, 0, 1, 0, 0, 5, 0, "Segoe UI")');
        if ($this->hUiFont <= 0) $this->hUiFont = (int)$this->win->ffi->CbordExec('GetStockObject(17)');
        if ($this->hUiFont <= 0) return;

        $keys = [
            'lblProjectDir', 'txtProjectDir', 'btnRenameProj', 'btnDeleteProj', 'btnDeleteFile',
            'btnSaveForm', 'btnLoadForm', 'btnViewCode', 'btnExportRc', 'btnRunApp', 'btnDeleteCtrl', 'btnCreateMod',
            'grpToolbox', 'toolButton', 'toolTextBox', 'toolLabel', 'toolCheckBox', 'toolComboBox', 'toolListBox', 'toolProgress',
            'lblProjTree', 'projectTree', 'grpProps', 'lblName', 'propName', 'lblText', 'propText',
            'lblX', 'propX', 'lblY', 'propY', 'lblW', 'propW', 'lblH', 'propH', 'btnApplyProps', 'statusLabel'
        ];
        foreach ($keys as $k) {
            $h = $this->ctrls->get($k);
            if ($h > 0) $this->win->ffi->CbordExec("SendMessageA($h, 0x0030, {$this->hUiFont}, 1)");
        }
    }

    public function putRecord(int $id, array $rec): void {
        $json = json_encode($rec);
        $len  = strlen($json) + 1;
        if ($this->trackFfi !== null) {
            $this->trackFfi->_FG_LetEx(0, $id, $len);
            $buf = $this->trackFfi->new("char[$len]");
            FFI::memcpy($buf, $json . "\0", $len);
            $this->trackFfi->_FG_SetEx(0, $id, FFI::addr($buf), $len);
        }
        $this->localShadow[$id] = $rec;
    }

    public function getRecord(int $id): ?array {
        if ($this->trackFfi !== null) {
            $ptr = $this->trackFfi->_FG_GetEx(0, $id);
            if ($ptr !== null) {
                $dec = json_decode(FFI::string($this->trackFfi->cast("char*", $ptr)), true);
                if (is_array($dec)) return $dec;
            }
        }
        return $this->localShadow[$id] ?? null;
    }

    public function removeRecord(int $id): void {
        if ($this->trackFfi !== null) $this->trackFfi->_FG_DelEx(0, $id);
        unset($this->localShadow[$id]);
        $this->controlIds = array_values(array_filter($this->controlIds, fn($v) => $v !== $id));
    }

    public function setCtrlText(string $ctrlKey, string $text): void {
        $hCtrl = $this->ctrls->get($ctrlKey);
        if ($hCtrl <= 0) return;
        $esc = str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\"', '\r', '\n'], $text);
        $this->win->ffi->CbordExec("SetWindowTextA($hCtrl, \"$esc\")");
    }

    public function getCtrlText(string $ctrlKey): string {
        $hCtrl = $this->ctrls->get($ctrlKey);
        if ($hCtrl <= 0) return '';
        $buf = $this->win->ffi->new("char[512]");
        $ptr = (int)$this->win->ffi->cast("intptr_t", FFI::addr($buf))->cdata;
        $this->win->ffi->CbordExec("GetWindowTextA($hCtrl, $ptr, 512)");
        return FFI::string($buf);
    }

    public function setStatus(string $msg): void {
        $this->setCtrlText('statusLabel', $msg);
    }

    public function writeFile(string $path, string $content): void {
        if ($this->fioFfi !== null) {
            $ok = (int)$this->fioFfi->AvisFio_WriteAllUtf8W($this->toWide($path), $content, strlen($content));
            if ($ok !== 0) return;
        }
        file_put_contents($path, $content);
    }

    public function readFile(string $path): string {
        if ($this->fioFfi !== null) {
            $wPath = $this->toWide($path);
            if ($this->fioFfi->AvisFio_FileExistsW($wPath) != 0) {
                $outLen = $this->fioFfi->new("uint32_t");
                $ptr    = $this->fioFfi->AvisFio_ReadAllUtf8W($wPath, FFI::addr($outLen));
                if ($ptr !== null) {
                    $str = FFI::string($ptr, (int)$outLen->cdata);
                    $this->fioFfi->AvisFio_FreeBuffer($ptr);
                    if ($str !== '') return $str;
                }
            }
        }
return file_exists($path) ? (file_get_contents($path) ?: '') : '';
}
public function shutdown(): void {
if ($this->trackFfi !== null) $this->trackFfi->ShutdownTrackerEngine();
}
}