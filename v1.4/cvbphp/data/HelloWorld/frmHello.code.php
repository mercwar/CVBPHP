<?php
declare(strict_types=1);

function frmHello_OnEvent(object $DLL, object $form, string $eventName, array $args = []): mixed
{
    $fn = 'frmHello_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmHello_Load(object $DLL, object $form): void
{
    $form->bridge->pushControlTextToWin32($form, 'lblGreeting', 'Enter your name below:');
    $form->bridge->pushControlTextToWin32($form, 'txtName', 'World');
}

function frmHello_Resize(object $DLL, object $form, int $width, int $height): void
{
    $form->properties['ClientWidth']  = $width;
    $form->properties['ClientHeight'] = $height;
}

function frmHello_ContextMenu(object $DLL, object $form, int $x, int $y): void
{
    $hPopup = (int) $form->bridge->callRedist('avis_menu.dll', 'AvisMenu_CreatePopup', []);
    $form->bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', [$hPopup, 2001, '&Reset Name', 0]);
    $form->bridge->callRedist('avis_menu.dll', 'AvisMenu_AppendItemA', [$hPopup, 2002, '&About', 0]);
    $picked = (int) $form->bridge->callRedist('avis_menu.dll', 'AvisMenu_ShowContextMenu', [$hPopup, $form->hwnd, $x, $y]);

    if ($picked === 2001) {
        $form->bridge->pushControlTextToWin32($form, 'txtName', 'World');
        $form->bridge->pushControlTextToWin32($form, 'lblGreeting', 'Enter your name below:');
    } elseif ($picked === 2002) {
        $form->bridge->callWin32('user32.dll', 'MessageBoxA', [$form->hwnd, 'CVBPHP v1.4 Runtime Engine', 'About HelloWorld', 64]);
    }
}

function frmHello_Unload(object $DLL, object $form, int &$cancel): void
{
    // Clean shutdown hook
}

function txtName_OnEvent(object $DLL, object $form, string $eventName, array $args = []): mixed
{
    $fn = 'txtName_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function txtName_Change(object $DLL, object $form): void
{
    $current = (string) ($form->controls['txtName']['Text'] ?? '');
    $form->bridge->pushControlTextToWin32($form, 'lblGreeting', 'Typing: ' . $current);
}

function cmdSayHello_OnEvent(object $DLL, object $form, string $eventName, array $args = []): mixed
{
    $fn = 'cmdSayHello_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function cmdSayHello_Click(object $DLL, object $form): void
{
    $name = trim((string) ($form->controls['txtName']['Text'] ?? 'World'));
    if ($name === '') {
        $name = 'World';
    }

    $greeting = 'Hello, ' . $name . '!';
    $form->bridge->pushControlTextToWin32($form, 'lblGreeting', $greeting);
    $form->bridge->callWin32('user32.dll', 'MessageBoxA', [$form->hwnd, $greeting, 'Hello World', 64]);
}

function mnuFile_1001_Click(object $DLL, object $form): void
{
    $form->bridge->pushControlTextToWin32($form, 'txtName', 'World');
    $form->bridge->pushControlTextToWin32($form, 'lblGreeting', 'Enter your name below:');
}