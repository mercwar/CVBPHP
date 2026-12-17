<?php
foreach (glob(__DIR__ . '\mods\*.php') ?: array() as $__mod) {
    require_once $__mod;
}

$runner = realpath(__DIR__ . '\..\..\..\common\runner.php');
$rcFile = __DIR__ . '\MSVC.rc';
$argv = array($runner, $rcFile);
$argc = 2;
require $runner;
function Form_Load(AvisFormContext $DLL): void {
    MsvcEngineIde::boot($DLL, __DIR__);
}

function Form_Resize(AvisFormContext $DLL): void {
}

function Form_Paint(AvisFormContext $DLL): void {
}

function Form_KeyDown(AvisFormContext $DLL): void {
    MsvcEngineIde::onKeyDown($DLL);
}

function Form_Tick(AvisFormContext $DLL): void {
}

function Form_Unload(AvisFormContext $DLL): void {
    MsvcEngineIde::shutdown($DLL);
}

function button_1095_Click(AvisFormContext $DLL): void {
    MsvcEngineIde::detectVcvars($DLL);
}

function combobox_1097_Change(AvisFormContext $DLL): void {
    MsvcEngineIde::onTargetTypeChanged($DLL);
}

function combobox_1099_Change(AvisFormContext $DLL): void {
    MsvcEngineIde::onConfigChanged($DLL);
}

function button_1104_Click(AvisFormContext $DLL): void {
    MsvcEngineIde::createNewFile($DLL);
}

function button_1105_Click(AvisFormContext $DLL): void {
    MsvcEngineIde::saveCurrent($DLL);
}

function button_1106_Click(AvisFormContext $DLL): void {
    MsvcEngineIde::buildProject($DLL);
}

function button_1107_Click(AvisFormContext $DLL): void {
    MsvcEngineIde::cleanArtifacts($DLL);
}

function button_1108_Click(AvisFormContext $DLL): void {
    MsvcEngineIde::runTarget($DLL);
}

function listbox_1111_Change(AvisFormContext $DLL): void {
    MsvcEngineIde::onFileListSelect($DLL);
}

function static_1093_Click(AvisFormContext $DLL): void {
}

function static_1093_DblClick(AvisFormContext $DLL): void {
}

function static_1093_MouseDown(AvisFormContext $DLL): void {
}

function static_1093_MouseUp(AvisFormContext $DLL): void {
}

function edit_1094_Click(AvisFormContext $DLL): void {
}

function edit_1094_DblClick(AvisFormContext $DLL): void {
}

function edit_1094_GotFocus(AvisFormContext $DLL): void {
}

function edit_1094_LostFocus(AvisFormContext $DLL): void {
}

function edit_1094_MouseDown(AvisFormContext $DLL): void {
}

function edit_1094_MouseUp(AvisFormContext $DLL): void {
}

function edit_1094_KeyDown(AvisFormContext $DLL): void {
}

function edit_1094_Change(AvisFormContext $DLL): void {
}

function button_1095_DblClick(AvisFormContext $DLL): void {
}

function button_1095_GotFocus(AvisFormContext $DLL): void {
}

function button_1095_LostFocus(AvisFormContext $DLL): void {
}

function button_1095_MouseDown(AvisFormContext $DLL): void {
}

function button_1095_MouseUp(AvisFormContext $DLL): void {
}

function button_1095_KeyDown(AvisFormContext $DLL): void {
}

function static_1096_Click(AvisFormContext $DLL): void {
}

function static_1096_DblClick(AvisFormContext $DLL): void {
}

function static_1096_MouseDown(AvisFormContext $DLL): void {
}

function static_1096_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1097_Click(AvisFormContext $DLL): void {
}

function combobox_1097_DblClick(AvisFormContext $DLL): void {
}

function combobox_1097_GotFocus(AvisFormContext $DLL): void {
}

function combobox_1097_LostFocus(AvisFormContext $DLL): void {
}

function combobox_1097_MouseDown(AvisFormContext $DLL): void {
}

function combobox_1097_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1097_KeyDown(AvisFormContext $DLL): void {
}

function combobox_1097_DropDown(AvisFormContext $DLL): void {
}

function static_1098_Click(AvisFormContext $DLL): void {
}

function static_1098_DblClick(AvisFormContext $DLL): void {
}

function static_1098_MouseDown(AvisFormContext $DLL): void {
}

function static_1098_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1099_Click(AvisFormContext $DLL): void {
}

function combobox_1099_DblClick(AvisFormContext $DLL): void {
}

function combobox_1099_GotFocus(AvisFormContext $DLL): void {
}

function combobox_1099_LostFocus(AvisFormContext $DLL): void {
}

function combobox_1099_MouseDown(AvisFormContext $DLL): void {
}

function combobox_1099_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1099_KeyDown(AvisFormContext $DLL): void {
}

function combobox_1099_DropDown(AvisFormContext $DLL): void {
}

function static_1100_Click(AvisFormContext $DLL): void {
}

function static_1100_DblClick(AvisFormContext $DLL): void {
}

function static_1100_MouseDown(AvisFormContext $DLL): void {
}

function static_1100_MouseUp(AvisFormContext $DLL): void {
}

function edit_1101_Click(AvisFormContext $DLL): void {
}

function edit_1101_DblClick(AvisFormContext $DLL): void {
}

function edit_1101_GotFocus(AvisFormContext $DLL): void {
}

function edit_1101_LostFocus(AvisFormContext $DLL): void {
}

function edit_1101_MouseDown(AvisFormContext $DLL): void {
}

function edit_1101_MouseUp(AvisFormContext $DLL): void {
}

function edit_1101_KeyDown(AvisFormContext $DLL): void {
}

function edit_1101_Change(AvisFormContext $DLL): void {
}

function static_1102_Click(AvisFormContext $DLL): void {
}

function static_1102_DblClick(AvisFormContext $DLL): void {
}

function static_1102_MouseDown(AvisFormContext $DLL): void {
}

function static_1102_MouseUp(AvisFormContext $DLL): void {
}

function edit_1103_Click(AvisFormContext $DLL): void {
}

function edit_1103_DblClick(AvisFormContext $DLL): void {
}

function edit_1103_GotFocus(AvisFormContext $DLL): void {
}

function edit_1103_LostFocus(AvisFormContext $DLL): void {
}

function edit_1103_MouseDown(AvisFormContext $DLL): void {
}

function edit_1103_MouseUp(AvisFormContext $DLL): void {
}

function edit_1103_KeyDown(AvisFormContext $DLL): void {
}

function edit_1103_Change(AvisFormContext $DLL): void {
}

function button_1104_DblClick(AvisFormContext $DLL): void {
}

function button_1104_GotFocus(AvisFormContext $DLL): void {
}

function button_1104_LostFocus(AvisFormContext $DLL): void {
}

function button_1104_MouseDown(AvisFormContext $DLL): void {
}

function button_1104_MouseUp(AvisFormContext $DLL): void {
}

function button_1104_KeyDown(AvisFormContext $DLL): void {
}

function button_1105_DblClick(AvisFormContext $DLL): void {
}

function button_1105_GotFocus(AvisFormContext $DLL): void {
}

function button_1105_LostFocus(AvisFormContext $DLL): void {
}

function button_1105_MouseDown(AvisFormContext $DLL): void {
}

function button_1105_MouseUp(AvisFormContext $DLL): void {
}

function button_1105_KeyDown(AvisFormContext $DLL): void {
}

function button_1106_DblClick(AvisFormContext $DLL): void {
}

function button_1106_GotFocus(AvisFormContext $DLL): void {
}

function button_1106_LostFocus(AvisFormContext $DLL): void {
}

function button_1106_MouseDown(AvisFormContext $DLL): void {
}

function button_1106_MouseUp(AvisFormContext $DLL): void {
}

function button_1106_KeyDown(AvisFormContext $DLL): void {
}

function button_1107_DblClick(AvisFormContext $DLL): void {
}

function button_1107_GotFocus(AvisFormContext $DLL): void {
}

function button_1107_LostFocus(AvisFormContext $DLL): void {
}

function button_1107_MouseDown(AvisFormContext $DLL): void {
}

function button_1107_MouseUp(AvisFormContext $DLL): void {
}

function button_1107_KeyDown(AvisFormContext $DLL): void {
}

function button_1108_DblClick(AvisFormContext $DLL): void {
}

function button_1108_GotFocus(AvisFormContext $DLL): void {
}

function button_1108_LostFocus(AvisFormContext $DLL): void {
}

function button_1108_MouseDown(AvisFormContext $DLL): void {
}

function button_1108_MouseUp(AvisFormContext $DLL): void {
}

function button_1108_KeyDown(AvisFormContext $DLL): void {
}

function msctls_progress32_1109_Click(AvisFormContext $DLL): void {
}

function msctls_progress32_1109_DblClick(AvisFormContext $DLL): void {
}

function msctls_progress32_1109_MouseDown(AvisFormContext $DLL): void {
}

function msctls_progress32_1109_MouseUp(AvisFormContext $DLL): void {
}

function msctls_progress32_1109_Change(AvisFormContext $DLL): void {
}

function static_1110_Click(AvisFormContext $DLL): void {
}

function static_1110_DblClick(AvisFormContext $DLL): void {
}

function static_1110_MouseDown(AvisFormContext $DLL): void {
}

function static_1110_MouseUp(AvisFormContext $DLL): void {
}

function listbox_1111_Click(AvisFormContext $DLL): void {
}

function listbox_1111_DblClick(AvisFormContext $DLL): void {
}

function listbox_1111_GotFocus(AvisFormContext $DLL): void {
}

function listbox_1111_LostFocus(AvisFormContext $DLL): void {
}

function listbox_1111_MouseDown(AvisFormContext $DLL): void {
}

function listbox_1111_MouseUp(AvisFormContext $DLL): void {
}

function listbox_1111_KeyDown(AvisFormContext $DLL): void {
}

function listbox_1111_Scroll(AvisFormContext $DLL): void {
}

function static_1112_Click(AvisFormContext $DLL): void {
}

function static_1112_DblClick(AvisFormContext $DLL): void {
}

function static_1112_MouseDown(AvisFormContext $DLL): void {
}

function static_1112_MouseUp(AvisFormContext $DLL): void {
}

function edit_1113_Click(AvisFormContext $DLL): void {
}

function edit_1113_DblClick(AvisFormContext $DLL): void {
}

function edit_1113_GotFocus(AvisFormContext $DLL): void {
}

function edit_1113_LostFocus(AvisFormContext $DLL): void {
}

function edit_1113_MouseDown(AvisFormContext $DLL): void {
}

function edit_1113_MouseUp(AvisFormContext $DLL): void {
}

function edit_1113_KeyDown(AvisFormContext $DLL): void {
}

function edit_1113_Change(AvisFormContext $DLL): void {
}

function static_1114_Click(AvisFormContext $DLL): void {
}

function static_1114_DblClick(AvisFormContext $DLL): void {
}

function static_1114_MouseDown(AvisFormContext $DLL): void {
}

function static_1114_MouseUp(AvisFormContext $DLL): void {
}

function edit_1115_Click(AvisFormContext $DLL): void {
}

function edit_1115_DblClick(AvisFormContext $DLL): void {
}

function edit_1115_GotFocus(AvisFormContext $DLL): void {
}

function edit_1115_LostFocus(AvisFormContext $DLL): void {
}

function edit_1115_MouseDown(AvisFormContext $DLL): void {
}

function edit_1115_MouseUp(AvisFormContext $DLL): void {
}

function edit_1115_KeyDown(AvisFormContext $DLL): void {
}

function edit_1115_Change(AvisFormContext $DLL): void {
}

function static_1001_Click(AvisFormContext $DLL): void {
}

function static_1001_DblClick(AvisFormContext $DLL): void {
}

function static_1001_MouseDown(AvisFormContext $DLL): void {
}

function static_1001_MouseUp(AvisFormContext $DLL): void {
}

function edit_1002_Click(AvisFormContext $DLL): void {
}

function edit_1002_DblClick(AvisFormContext $DLL): void {
}

function edit_1002_GotFocus(AvisFormContext $DLL): void {
}

function edit_1002_LostFocus(AvisFormContext $DLL): void {
}

function edit_1002_MouseDown(AvisFormContext $DLL): void {
}

function edit_1002_MouseUp(AvisFormContext $DLL): void {
}

function edit_1002_KeyDown(AvisFormContext $DLL): void {
}

function edit_1002_Change(AvisFormContext $DLL): void {
}

function button_1003_Click(AvisFormContext $DLL): void {
}

function button_1003_DblClick(AvisFormContext $DLL): void {
}

function button_1003_GotFocus(AvisFormContext $DLL): void {
}

function button_1003_LostFocus(AvisFormContext $DLL): void {
}

function button_1003_MouseDown(AvisFormContext $DLL): void {
}

function button_1003_MouseUp(AvisFormContext $DLL): void {
}

function button_1003_KeyDown(AvisFormContext $DLL): void {
}

function static_1004_Click(AvisFormContext $DLL): void {
}

function static_1004_DblClick(AvisFormContext $DLL): void {
}

function static_1004_MouseDown(AvisFormContext $DLL): void {
}

function static_1004_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1005_Click(AvisFormContext $DLL): void {
}

function combobox_1005_DblClick(AvisFormContext $DLL): void {
}

function combobox_1005_GotFocus(AvisFormContext $DLL): void {
}

function combobox_1005_LostFocus(AvisFormContext $DLL): void {
}

function combobox_1005_MouseDown(AvisFormContext $DLL): void {
}

function combobox_1005_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1005_KeyDown(AvisFormContext $DLL): void {
}

function combobox_1005_Change(AvisFormContext $DLL): void {
}

function combobox_1005_DropDown(AvisFormContext $DLL): void {
}

function static_1006_Click(AvisFormContext $DLL): void {
}

function static_1006_DblClick(AvisFormContext $DLL): void {
}

function static_1006_MouseDown(AvisFormContext $DLL): void {
}

function static_1006_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1007_Click(AvisFormContext $DLL): void {
}

function combobox_1007_DblClick(AvisFormContext $DLL): void {
}

function combobox_1007_GotFocus(AvisFormContext $DLL): void {
}

function combobox_1007_LostFocus(AvisFormContext $DLL): void {
}

function combobox_1007_MouseDown(AvisFormContext $DLL): void {
}

function combobox_1007_MouseUp(AvisFormContext $DLL): void {
}

function combobox_1007_KeyDown(AvisFormContext $DLL): void {
}

function combobox_1007_Change(AvisFormContext $DLL): void {
}

function combobox_1007_DropDown(AvisFormContext $DLL): void {
}

function static_1008_Click(AvisFormContext $DLL): void {
}

function static_1008_DblClick(AvisFormContext $DLL): void {
}

function static_1008_MouseDown(AvisFormContext $DLL): void {
}

function static_1008_MouseUp(AvisFormContext $DLL): void {
}

function edit_1009_Click(AvisFormContext $DLL): void {
}

function edit_1009_DblClick(AvisFormContext $DLL): void {
}

function edit_1009_GotFocus(AvisFormContext $DLL): void {
}

function edit_1009_LostFocus(AvisFormContext $DLL): void {
}

function edit_1009_MouseDown(AvisFormContext $DLL): void {
}

function edit_1009_MouseUp(AvisFormContext $DLL): void {
}

function edit_1009_KeyDown(AvisFormContext $DLL): void {
}

function edit_1009_Change(AvisFormContext $DLL): void {
}

function static_1010_Click(AvisFormContext $DLL): void {
}

function static_1010_DblClick(AvisFormContext $DLL): void {
}

function static_1010_MouseDown(AvisFormContext $DLL): void {
}

function static_1010_MouseUp(AvisFormContext $DLL): void {
}

function edit_1011_Click(AvisFormContext $DLL): void {
}

function edit_1011_DblClick(AvisFormContext $DLL): void {
}

function edit_1011_GotFocus(AvisFormContext $DLL): void {
}

function edit_1011_LostFocus(AvisFormContext $DLL): void {
}

function edit_1011_MouseDown(AvisFormContext $DLL): void {
}

function edit_1011_MouseUp(AvisFormContext $DLL): void {
}

function edit_1011_KeyDown(AvisFormContext $DLL): void {
}

function edit_1011_Change(AvisFormContext $DLL): void {
}

function button_1012_Click(AvisFormContext $DLL): void {
}

function button_1012_DblClick(AvisFormContext $DLL): void {
}

function button_1012_GotFocus(AvisFormContext $DLL): void {
}

function button_1012_LostFocus(AvisFormContext $DLL): void {
}

function button_1012_MouseDown(AvisFormContext $DLL): void {
}

function button_1012_MouseUp(AvisFormContext $DLL): void {
}

function button_1012_KeyDown(AvisFormContext $DLL): void {
}

function button_1013_Click(AvisFormContext $DLL): void {
}

function button_1013_DblClick(AvisFormContext $DLL): void {
}

function button_1013_GotFocus(AvisFormContext $DLL): void {
}

function button_1013_LostFocus(AvisFormContext $DLL): void {
}

function button_1013_MouseDown(AvisFormContext $DLL): void {
}

function button_1013_MouseUp(AvisFormContext $DLL): void {
}

function button_1013_KeyDown(AvisFormContext $DLL): void {
}

function button_1014_Click(AvisFormContext $DLL): void {
}

function button_1014_DblClick(AvisFormContext $DLL): void {
}

function button_1014_GotFocus(AvisFormContext $DLL): void {
}

function button_1014_LostFocus(AvisFormContext $DLL): void {
}

function button_1014_MouseDown(AvisFormContext $DLL): void {
}

function button_1014_MouseUp(AvisFormContext $DLL): void {
}

function button_1014_KeyDown(AvisFormContext $DLL): void {
}

function button_1015_Click(AvisFormContext $DLL): void {
}

function button_1015_DblClick(AvisFormContext $DLL): void {
}

function button_1015_GotFocus(AvisFormContext $DLL): void {
}

function button_1015_LostFocus(AvisFormContext $DLL): void {
}

function button_1015_MouseDown(AvisFormContext $DLL): void {
}

function button_1015_MouseUp(AvisFormContext $DLL): void {
}

function button_1015_KeyDown(AvisFormContext $DLL): void {
}

function button_1016_Click(AvisFormContext $DLL): void {
}

function button_1016_DblClick(AvisFormContext $DLL): void {
}

function button_1016_GotFocus(AvisFormContext $DLL): void {
}

function button_1016_LostFocus(AvisFormContext $DLL): void {
}

function button_1016_MouseDown(AvisFormContext $DLL): void {
}

function button_1016_MouseUp(AvisFormContext $DLL): void {
}

function button_1016_KeyDown(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_Click(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_DblClick(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_MouseDown(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_MouseUp(AvisFormContext $DLL): void {
}

function msctls_progress32_1017_Change(AvisFormContext $DLL): void {
}

function static_1018_Click(AvisFormContext $DLL): void {
}

function static_1018_DblClick(AvisFormContext $DLL): void {
}

function static_1018_MouseDown(AvisFormContext $DLL): void {
}

function static_1018_MouseUp(AvisFormContext $DLL): void {
}

function listbox_1019_Click(AvisFormContext $DLL): void {
}

function listbox_1019_DblClick(AvisFormContext $DLL): void {
}

function listbox_1019_GotFocus(AvisFormContext $DLL): void {
}

function listbox_1019_LostFocus(AvisFormContext $DLL): void {
}

function listbox_1019_MouseDown(AvisFormContext $DLL): void {
}

function listbox_1019_MouseUp(AvisFormContext $DLL): void {
}

function listbox_1019_KeyDown(AvisFormContext $DLL): void {
}

function listbox_1019_Change(AvisFormContext $DLL): void {
}

function listbox_1019_Scroll(AvisFormContext $DLL): void {
}

function static_1020_Click(AvisFormContext $DLL): void {
}

function static_1020_DblClick(AvisFormContext $DLL): void {
}

function static_1020_MouseDown(AvisFormContext $DLL): void {
}

function static_1020_MouseUp(AvisFormContext $DLL): void {
}

function edit_1021_Click(AvisFormContext $DLL): void {
}

function edit_1021_DblClick(AvisFormContext $DLL): void {
}

function edit_1021_GotFocus(AvisFormContext $DLL): void {
}

function edit_1021_LostFocus(AvisFormContext $DLL): void {
}

function edit_1021_MouseDown(AvisFormContext $DLL): void {
}

function edit_1021_MouseUp(AvisFormContext $DLL): void {
}

function edit_1021_KeyDown(AvisFormContext $DLL): void {
}

function edit_1021_Change(AvisFormContext $DLL): void {
}

function static_1022_Click(AvisFormContext $DLL): void {
}

function static_1022_DblClick(AvisFormContext $DLL): void {
}

function static_1022_MouseDown(AvisFormContext $DLL): void {
}

function static_1022_MouseUp(AvisFormContext $DLL): void {
}

function edit_1023_Click(AvisFormContext $DLL): void {
}

function edit_1023_DblClick(AvisFormContext $DLL): void {
}

function edit_1023_GotFocus(AvisFormContext $DLL): void {
}

function edit_1023_LostFocus(AvisFormContext $DLL): void {
}

function edit_1023_MouseDown(AvisFormContext $DLL): void {
}

function edit_1023_MouseUp(AvisFormContext $DLL): void {
}

function edit_1023_KeyDown(AvisFormContext $DLL): void {
}

function edit_1023_Change(AvisFormContext $DLL): void {
}
