<?php
$modFiles = glob(__DIR__ . DIRECTORY_SEPARATOR . 'mods' . DIRECTORY_SEPARATOR . '*.php');
if (is_array($modFiles)) {
    foreach ($modFiles as $__mod) {
        require_once $__mod;
    }
}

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
