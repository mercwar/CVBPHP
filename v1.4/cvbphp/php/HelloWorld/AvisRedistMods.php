<?php
declare(strict_types=1);

class AvisRedistMods
{
    public object $DLL;
    public string $redistDllDir;

    /** @var array<string, mixed> */
    public array $loadedHandles = [];

    public function __construct(object $DLL, string $redistDllDir)
    {
        $this->DLL          = $DLL;
        $this->redistDllDir = rtrim($redistDllDir, '/' . chr(92));
    }

    public function load(string $dllFileName): mixed
    {
        if (isset($this->loadedHandles[$dllFileName])) {
            return $this->loadedHandles[$dllFileName];
        }

        $fullDll = $this->redistDllDir !== ''
            ? $this->redistDllDir . DIRECTORY_SEPARATOR . $dllFileName
            : $dllFileName;

        $handle = avis_load_dll($fullDll);
        $this->loadedHandles[$dllFileName] = $handle;
        return $handle;
    }

    public function call(string $dllFileName, string $symbol, array $args = []): mixed
    {
        $handle = $this->load($dllFileName);
        return avis_call_dll($handle, $symbol, ...$args);
    }
}
