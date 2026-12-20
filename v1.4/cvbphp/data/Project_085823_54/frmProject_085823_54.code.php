<?php
declare(strict_types=1);

function frmProject_085823_54_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'frmProject_085823_54_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmProject_085823_54_Load(object $DLL, object $form): void
{
}

function frmProject_085823_54_cmdAction_Click(object $DLL, object $form): void
{
    $form->bridge->callWin32('user32.dll', 'MessageBoxA', array($form->hwnd, 'Hello from frmProject_085823_54!', 'Project_085823_54', 64));
}
