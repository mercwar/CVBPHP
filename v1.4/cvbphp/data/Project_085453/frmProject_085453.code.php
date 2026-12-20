<?php
declare(strict_types=1);

function frmProject_085453_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'frmProject_085453_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmProject_085453_Load(object $DLL, object $form): void
{
}

function cmdAction_Click(object $DLL, object $form): void
{
    $form->bridge->callWin32('user32.dll', 'MessageBoxA', array($form->hwnd, 'Hello from frmProject_085453!', 'Project_085453', 64));
}
