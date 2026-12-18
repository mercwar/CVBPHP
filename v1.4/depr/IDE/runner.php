<?php
// C:\Mercwar-AI\CVBPHP\v1.4\IDE\runner.php
require_once __DIR__ . '\core\BootParams.php';
require_once __DIR__ . '\core\AvisBoot.php';

$target = $argv[1] ?? (__DIR__ . '\ide.avis');
$params = avis_boot_params($target, $argv ?? [$target]);
$DLL    = avis_boot_init($params);
avis_boot_run($DLL);
