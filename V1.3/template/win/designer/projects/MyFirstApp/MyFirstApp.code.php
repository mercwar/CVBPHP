<?php
foreach (glob(__DIR__ . '/mod_*.php') ?: [] as $__mod) {
    require_once $__mod;
}

function Form_Load(AvisFormContext $ctx): void {
    $ctx->exec('MessageBoxA(0, "I am CVBGOD, and I have given it to you!", "Hello from Joe Tron", 64)');
}

function Form_Unload(AvisFormContext $ctx): void {
    $ctx->exec('MessageBoxA(0, "I am CVBGOD, Thanks for trying CVBPHP!", "Good Bye from Joe Tron", 64)');
}
