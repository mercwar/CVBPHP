<?php
// C:\Mercwar-AI\CVBPHP\v1.3\IDE\runner.php
require_once __DIR__ . '\core\AvisBoot.php';

$target = $argv[1] ?? (__DIR__ . '\ide.avis');
$DLL = avis_boot_init($target, $argv ?? [$target]);
avis_boot_run($DLL);
