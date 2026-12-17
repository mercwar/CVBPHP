<?php
// C:\Mercwar-AI\CVBPHP\v1.3\template\example\bin_example.avis
require_once __DIR__ . '/../win/bin/app/where_bin.php';

$srcScript = __DIR__ . '/hello_bin_module.php';

// 1. Create a sample PHP/AVIS payload script if it doesn't exist yet
if (!is_file($srcScript)) {
    $payload = <<<'PHP'
<?php
// Executed from compiled AVISBIN1 .bin module
pclose(popen('start "" rundll32.exe cbord.dll,API MessageBox(0, "Loaded directly from V1.3\\template\\win\\bin\\app mirror!", "AVIS .bin Example", 0x00040040)', 'r'));
return [
    'status' => 'OK',
    'loaded_from' => __FILE__,
    'timestamp' => date('Y-m-d H:i:s'),
];
PHP;
    file_put_contents($srcScript, $payload);
}

// 2. Redirect target .bin output path into V1.3\template\win\bin\app\example\hello_bin_module.bin
$mirrorBinPath = avis_bin_mirror_path('example/hello_bin_module.php');

// 3. Build/pack AVISBIN1 .bin container if missing or outdated
$packAvisBin = static function (string $sourcePhp, string $destBin): bool {
    $code = file_get_contents($sourcePhp);
    if ($code === false) return false;

    // AVISBIN1 header + payload length + source/bytecode payload for avis_cache.c
    $header = "AVISBIN1" . pack('V', strlen($code));
    return file_put_contents($destBin, $header . $code) !== false;
};

if (!is_file($mirrorBinPath) || filemtime($mirrorBinPath) < filemtime($srcScript)) {
    $packAvisBin($srcScript, $mirrorBinPath);
}

// 4. Load and execute the mirrored .bin module via avis_where_bin()
$res = avis_where_bin('example/hello_bin_module', false, false, $packAvisBin);

echo "[AVIS BIN EXAMPLE] Mirror Path : $mirrorBinPath\n";
if (is_array($res)) {
    echo "[AVIS BIN EXAMPLE] Status      : " . ($res['status'] ?? 'DONE') . "\n";
}
