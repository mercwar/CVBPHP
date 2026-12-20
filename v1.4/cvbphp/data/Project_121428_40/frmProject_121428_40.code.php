<?php
declare(strict_types=1);

function frmProject_121428_40_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'frmProject_121428_40_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmProject_121428_40_Load(object $DLL, object $form): void
{
}
