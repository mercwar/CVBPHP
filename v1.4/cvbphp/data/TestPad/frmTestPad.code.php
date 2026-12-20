<?php
declare(strict_types=1);

function frmTestPad_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'frmTestPad_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmTestPad_Load(object $DLL, object $form): void
{
}

function frmTestPad_Paint(object $DLL, object $form, int $hdc): void
{
}

function frmTestPad_Resize(object $DLL, object $form, int $width, int $height): void
{
    $form->properties['ClientWidth']  = $width;
    $form->properties['ClientHeight'] = $height;
}

function frmTestPad_Unload(object $DLL, object $form, int &$cancel): void
{
    $form->saveCookie();
}

function cmdTestBtn_Click(object $DLL, object $form): void
{
    $val = trim((string) ($form->controls['txtInput']['Text'] ?? ''));
    if ($val === '') {
        $val = '(empty)';
    }
    $form->bridge->pushControlTextToWin32($form, 'lblTitle', 'Test Result: ' . $val);
    $form->saveCookie();
}

function cmdClearBtn_Click(object $DLL, object $form): void
{
    $form->bridge->pushControlTextToWin32($form, 'txtInput', '');
    $form->bridge->pushControlTextToWin32($form, 'lblTitle', 'TestPad Cleared');
    $form->saveCookie();
}
