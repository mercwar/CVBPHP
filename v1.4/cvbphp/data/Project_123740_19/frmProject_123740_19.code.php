<?php
declare(strict_types=1);

function frmProject_123740_19_OnEvent(object $DLL, object $form, string $eventName, array $args = array()): mixed
{
    $fn = 'frmProject_123740_19_' . $eventName;
    return function_exists($fn) ? $fn($DLL, $form, ...$args) : null;
}

function frmProject_123740_19_Load(object $DLL, object $form): void
{
}

function CustomProc_135604(object $DLL, object $form): void
{
}
