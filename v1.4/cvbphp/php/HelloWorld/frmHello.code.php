<?php
declare(strict_types=1);

function frmHello_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'frmHello_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmHello_Load(object $DLL, object $form): void
{
}

function frmHello_Paint(object $DLL, object $form, int $hdc): void
{
}

function frmHello_Resize(object $DLL, object $form, int $width, int $height): void
{
    $form->properties['ClientWidth']  = $width;
    $form->properties['ClientHeight'] = $height;
}

function frmHello_Unload(object $DLL, object $form, int &$cancel): void
{
    $form->saveCookie();
}

function cmdGreet_Click(object $DLL, object $form): void
{
    $userName = trim((string) ($form->controls['txtName']['Text'] ?? 'World'));
    if ($userName === '') {
        $userName = 'World';
    }
    $msg = "Hello, {$userName}! Running inside CVBPHP v1.4 MDI.";
    $form->bridge->pushControlTextToWin32($form, 'lblGreeting', $msg);
    $form->saveCookie();
}
