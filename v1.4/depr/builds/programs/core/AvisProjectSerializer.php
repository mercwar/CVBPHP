<?php
declare(strict_types=1);

/**
 * CVBPHP v1.4 — Visual Form (.cvbproj) Serializer & Standalone .avis Compiler
 * Location: programs\core\AvisProjectSerializer.php
 */
final class AvisProjectSerializer
{
    private AvisDllMatrix $matrix;

    public function __construct(AvisDllMatrix $matrix)
    {
        $this->matrix = $matrix;
    }

    /**
     * @param array<string, mixed> $formSpec
     * @param array<int, array<string, mixed>> $controls
     */
    public function saveProject(string $projPath, array $formSpec, array $controls, string $userCode): bool
    {
        $payload = [
            'language' => 'CVBPHP',
            'version'  => '1.4',
            'form'     => $formSpec,
            'controls' => array_values($controls),
            'code'     => $userCode,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }

        return file_put_contents($projPath, $json) !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function loadProject(string $projPath): ?array
    {
        if (!is_file($projPath)) {
            return null;
        }
        $raw  = (string) file_get_contents($projPath);
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /**
     * Compiles the Visual Basic form layout + user event handlers into a runnable .avis script.
     *
     * @param array<string, mixed> $formSpec
     * @param array<int, array<string, mixed>> $controls
     */
    public function buildRunnableAvis(string $outAvisPath, array $formSpec, array $controls, string $userCode): string
    {
        $title  = addslashes((string) ($formSpec['caption'] ?? 'Form1'));
        $width  = (int) ($formSpec['width'] ?? 800);
        $height = (int) ($formSpec['height'] ?? 560);

        $ctrlInitLines = [];
        $varMapLines   = [];
        $dispatchCases = [];

        foreach ($controls as $ctrl) {
            $name   = preg_replace('/[^A-Za-z0-9_]/', '', (string) $ctrl['name']) ?: 'ctrl1';
            $type   = strtoupper((string) $ctrl['type']);
            $id     = (int) $ctrl['id'];
            $cap    = addslashes((string) $ctrl['caption']);
            $x      = (int) $ctrl['x'];
            $y      = (int) $ctrl['y'];
            $w      = (int) $ctrl['w'];
            $h      = (int) $ctrl['h'];
            $style  = (int) ($ctrl['style'] ?? 0);

            $ctrlInitLines[] = sprintf(
                "        \$this->controls['%s'] = \$this->ui->createControl(\$this->hwndForm, '%s', %d, '%s', %d, %d, %d, %d, %d);",
                $name,
                $type,
                $id,
                $cap,
                $x,
                $y,
                $w,
                $h,
                $style
            );
            $varMapLines[] = sprintf("        \$%s = \$this->controls['%s'];", $name, $name);

            if ($type === 'BUTTON') {
                $dispatchCases[] = sprintf(
                    "                case %d:\n                    if (method_exists(\$this, '%s_Click')) { \$this->%s_Click(); }\n                    break;",
                    $id,
                    $name,
                    $name
                );
            } elseif ($type === 'EDIT' || $type === 'LISTBOX' || $type === 'COMBOBOX') {
                $dispatchCases[] = sprintf(
                    "                case %d:\n                    if (method_exists(\$this, '%s_Change')) { \$this->%s_Change(); }\n                    break;",
                    $id,
                    $name,
                    $name
                );
            }
        }

        $initBlock     = implode("\n", $ctrlInitLines);
        $dispatchBlock = implode("\n", $dispatchCases);

        $indentedUserCode = implode("\n", array_map(
            static fn(string $line): string => '    ' . $line,
            preg_split('/\r\n|\r|\n/', trim($userCode)) ?: []
        ));

        $script = <<<PHP
<?php
declare(strict_types=1);
set_time_limit(0);

\$rootDir = dirname(__DIR__, 2);
require_once \$rootDir . '\\programs\\core\\AvisDllMatrix.php';
require_once \$rootDir . '\\programs\\core\\AvisUiEngine.php';
require_once \$rootDir . '\\programs\\core\\AvisRealtimeBus.php';

final class CvbGeneratedApp
{
    public AvisDllMatrix \$matrix;
    public AvisUiEngine \$ui;
    public AvisRealtimeBus \$bus;
    public int \$hwndForm = 0;

    /** @var array<string, int> */
    public array \$controls = [];

    public function __construct()
    {
        \$rootDir      = dirname(__DIR__, 2);
        \$this->matrix = new AvisDllMatrix(\$rootDir);
        \$this->matrix->bootAll();
        \$this->ui     = new AvisUiEngine(\$this->matrix);
        \$this->bus    = new AvisRealtimeBus(\$this->matrix);
    }

    public function run(): void
    {
        \$this->hwndForm = \$this->ui->createWindow(0, 0, '{$title}', 140, 100, {$width}, {$height});
        if (\$this->hwndForm === 0) {
            return;
        }

{$initBlock}

        if (method_exists(\$this, 'Form_Load')) {
            \$this->Form_Load();
        }

        \$this->ui->show(\$this->hwndForm, 5);

        while ((int) \$this->matrix->win32('IsWindow', \$this->hwndForm) !== 0) {
            if (\$this->ui->pumpMessages(0, 64) < 0) {
                break;
            }
            while ((\$cmd = \$this->ui->popCommand(\$this->hwndForm)) !== null) {
                switch (\$cmd['ctrlId']) {
{$dispatchBlock}
                }
            }
            \$this->matrix->win32('Sleep', 10);
        }
    }

{$indentedUserCode}
}

\$app = new CvbGeneratedApp();
\$app->run();
PHP;

        file_put_contents($outAvisPath, $script . "\r\n");
        return $outAvisPath;
    }
}
