<?php
foreach (glob(__DIR__ . '/mods/*.php') ?: [] as $__mod) {
    require_once $__mod;
}

function Form_Load(AvisFormContext $DLL): void {
    $DLL->exec('MessageBoxA(0, "I am CVBGOD, and I have given it to you!", "Hello from Joe Tron", 64)');
}

function Form_Resize(AvisFormContext $DLL): void {
}

function Form_Paint(AvisFormContext $DLL): void {
}

function Form_KeyDown(AvisFormContext $DLL): void {
}

function Form_Tick(AvisFormContext $DLL): void {
}

function Form_Unload(AvisFormContext $DLL): void {
    $DLL->exec('MessageBoxA(0, "I am CVBGOD, Thanks for trying CVBPHP!", "Good Bye from Joe Tron", 64)');
}
