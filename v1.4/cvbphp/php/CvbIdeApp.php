<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbResourceProcessor.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbDarkTheme.php';

class CvbIdeApp
{
    public object $DLL;
    public string $v14Root;
    public string $cvbphpRoot;
    public string $avisDir;
    public string $dataDir;
    public string $phpDir;

    public string $settingsDat;
    public string $settingsIni;
    public string $settingsJson;

    public int $hwndMain = 0;
    public int $hMenuBar = 0;

    /** @var array<string, string> */
    public array $dat = [];

    /** @var array<string, array<string, string>> */
    public array $ini = [];

    /** @var array<string, mixed> */
    public array $json = [];

    public CvbResourceProcessor $processor;

    public function __construct(object $DLL)
    {
        $this->DLL = $DLL;

        $this->cvbphpRoot   = dirname(__DIR__);
        $this->v14Root      = dirname($this->cvbphpRoot);
        $this->avisDir      = $this->cvbphpRoot . DIRECTORY_SEPARATOR . 'avis';
        $this->dataDir      = $this->cvbphpRoot . DIRECTORY_SEPARATOR . 'data';
        $this->phpDir       = __DIR__;

        $this->settingsDat  = $this->dataDir . DIRECTORY_SEPARATOR . 'ide_settings.dat';
        $this->settingsIni  = $this->dataDir . DIRECTORY_SEPARATOR . 'ide_config.ini';
        $this->settingsJson = $this->dataDir . DIRECTORY_SEPARATOR . 'ide_manifest.json';

        $this->loadAllDataFiles();
        $this->processor = new CvbResourceProcessor($this);
        CvbDarkTheme::enableAppDarkMenus($this->processor->bridge);
    }

    public function resolvePath(string $relativePath): string
    {
        $normalized = str_replace(['/', chr(92)], DIRECTORY_SEPARATOR, ltrim($relativePath, '/' . chr(92)));
        return $this->cvbphpRoot . DIRECTORY_SEPARATOR . $normalized;
    }

    public function resolveDataPath(string $fileName): string
    {
        $normalized = str_replace(['/', chr(92)], DIRECTORY_SEPARATOR, ltrim($fileName, '/' . chr(92)));
        return $this->dataDir . DIRECTORY_SEPARATOR . $normalized;
    }

    public function resolvePhpPath(string $fileName): string
    {
        $normalized = str_replace(['/', chr(92)], DIRECTORY_SEPARATOR, ltrim($fileName, '/' . chr(92)));
        return $this->phpDir . DIRECTORY_SEPARATOR . $normalized;
    }

    public function loadAllDataFiles(): void
    {
        foreach (file($this->settingsDat, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $eq = strpos($line, '=');
            if ($eq !== false) {
                $k = trim(substr($line, 0, $eq));
                $v = trim(substr($line, $eq + 1));
                $this->dat[$k] = $v;
            }
        }

        $this->ini  = parse_ini_file($this->settingsIni, true, INI_SCANNER_RAW);
        $this->json = json_decode((string) file_get_contents($this->settingsJson), true);
    }

    public function saveDat(): void
    {
        $buf = '';
        foreach ($this->dat as $k => $v) {
            $buf .= $k . '=' . $v . "\r\n";
        }
        file_put_contents($this->settingsDat, $buf);
    }

    public function saveIni(): void
    {
        $buf = '';
        foreach ($this->ini as $sec => $entries) {
            $buf .= '[' . $sec . "]\r\n";
            foreach ($entries as $k => $v) {
                $buf .= $k . '=' . $v . "\r\n";
            }
            $buf .= "\r\n";
        }
        file_put_contents($this->settingsIni, $buf);
    }

    public function saveJson(): void
    {
        $encoded = json_encode($this->json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents($this->settingsJson, str_replace("\n", "\r\n", (string) $encoded) . "\r\n");
    }

    public function saveAllDataFiles(): void
    {
        $this->saveDat();
        $this->saveIni();
        $this->saveJson();
    }
}

$app = new CvbIdeApp($DLL);
$app->processor->mountAndExecute($app->resolvePath($app->dat['last_project']), true);
