<?php
declare(strict_types=1);

function frmUnit_123950_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'frmUnit_123950_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmUnit_123950_Load(object $DLL, object $form): void
{
}
