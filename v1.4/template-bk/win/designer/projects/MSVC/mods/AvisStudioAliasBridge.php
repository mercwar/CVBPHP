<?php
class AvisStudioAliasBridge {
    private const ALIAS_MAP = [
    'lblProj' => 'static_1358',
    'cmbProjects' => 'combobox_1359',
    'btnNewProj' => 'button_1360',
    'btnNewDll' => 'button_1361',
    'btnNewUnit' => 'button_1362',
    'btnSave' => 'button_1363',
    'lblType' => 'static_1364',
    'cmbTargetType' => 'combobox_1365',
    'txtFlags' => 'edit_1366',
    'txtLibs' => 'edit_1367',
    'btnBuild' => 'button_1368',
    'btnBuildAsync' => 'button_1369',
    'btnRun' => 'button_1370',
    'btnStop' => 'button_1371',
    'lblUrl' => 'static_1372',
    'txtUrl' => 'edit_1373',
    'btnFetchUrl' => 'button_1374',
    'btnWs2Async' => 'button_1375',
    'btnToggleWeb' => 'button_1376',
    'btnCloseTab' => 'button_1377',
    'btnStats' => 'button_1378',
    'tvProject' => 'systreeview32_1379',
    'lblCmd' => 'static_1380',
    'txtKernelCmd' => 'edit_1381',
    'btnExecCmd' => 'button_1382',
    'btnClearLog' => 'button_1383',
    'txtBuildLog' => 'edit_1384',
    'lblStatus' => 'static_1385',
    ];
    /**
    * Registers logical handle aliases on $DLL->handles so all existing classes
    * find both 'txtBuildLog' and 'edit_1384', 'tvProject' and 'systreeview32_1379', etc.
    */
    public static function bindDesignerHandles(AvisFormContext $DLL): void {
        foreach (self::ALIAS_MAP as $logical => $designerName) {
            if (isset($DLL->handles[$designerName]) && !isset($DLL->handles[$logical])) {
                $DLL->handles[$logical] = $DLL->handles[$designerName];
            }
        }
    }
}
