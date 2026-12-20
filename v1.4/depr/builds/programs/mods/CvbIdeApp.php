<?php
declare(strict_types=1);

require_once __DIR__ . '/AvisRedistMods.php';

class CvbIdeApp
{
    public object $DLL;
    public string $ideRoot;
    public string $dataDir;
    public string $settingsDat;
    public string $modsDir;

    public string $cbordDll = 'cbord.dll';
    public string $menuDll  = 'avis_menu.dll';
    public int $hwndMain    = 0;
    public int $hMenuBar    = 0;

    /** @var array<string, string> */
    public array $settings = [];

    public AvisRedistMods $mods;

    public function __construct(object $DLL)
    {
        $this->DLL = $DLL;

        $resolvedRoot = isset($DLL->vars['AVIS_IDE_ROOT']) && $DLL->vars['AVIS_IDE_ROOT'] !== ''
            ? (string) $DLL->vars['AVIS_IDE_ROOT']
            : (realpath(dirname(__DIR__, 2)) ?: dirname(__DIR__, 2));

        $this->ideRoot     = rtrim($resolvedRoot, '\\/');
        $this->dataDir     = $this->ideRoot . DIRECTORY_SEPARATOR . 'data';
        $this->settingsDat = $this->dataDir . DIRECTORY_SEPARATOR . 'ide_settings.dat';
        $this->modsDir     = __DIR__;

        $redistDllDir = $this->ideRoot
            . DIRECTORY_SEPARATOR . 'ext'
            . DIRECTORY_SEPARATOR . 'redist'
            . DIRECTORY_SEPARATOR . 'dll';

        $this->mods = new AvisRedistMods($DLL, is_dir($redistDllDir) ? $redistDllDir : '');
        $this->loadSettings();
    }

    public function resolvePath(string $relativePath): string
    {
        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relativePath, '/\\'));
        return $this->ideRoot . DIRECTORY_SEPARATOR . $normalized;
    }

    public function loadSettings(): void
    {
        $this->settings = [
            'window_title'  => 'CVBPHP v1.4 - Visual Basic Studio',
            'window_width'  => '1366',
            'window_height' => '768',
            'window_x'      => '100',
            'window_y'      => '80',
            'dark_mode'     => '1',
            'grid_size'     => '8',
            'show_grid'     => '1',
            'last_project'  => '',
        ];

        if (!is_file($this->settingsDat)) {
            $this->saveSettings();
            return;
        }

        $lines = file($this->settingsDat, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = trim(substr($line, 0, $eqPos));
            $val = trim(substr($line, $eqPos + 1));
            if ($key !== '') {
                $this->settings[$key] = $val;
            }
        }
    }

    public function saveSettings(): void
    {
        if (!is_dir($this->dataDir)) {
            mkdir($this->dataDir, 0777, true);
        }

        $buffer = '';
        foreach ($this->settings as $key => $val) {
            $buffer .= $key . '=' . $val . "\r\n";
        }
        file_put_contents($this->settingsDat, $buffer);
    }

    public function getSetting(string $key, string $default = ''): string
    {
        return $this->settings[$key] ?? $default;
    }

    public function setSetting(string $key, string $value): void
    {
        $this->settings[$key] = $value;
        $this->saveSettings();
    }
}

$app = new CvbIdeApp($DLL);
