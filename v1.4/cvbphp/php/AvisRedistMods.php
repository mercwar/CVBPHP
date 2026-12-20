<?php
declare(strict_types=1);

class AvisAtdl
{
    private string $dllPath;

    public function __construct(string $dllPath)
    {
        $this->dllPath = $dllPath;
    }

    public function invoke(string $symbol, array $args = []): mixed
    {
        return AvisRuntime::callDll($this->dllPath, $symbol, $args);
    }
}

class AvisCsv
{
    private string $dllPath;

    public function __construct(string $dllPath)
    {
        $this->dllPath = $dllPath;
    }

    public function invoke(string $symbol, array $args = []): mixed
    {
        return AvisRuntime::callDll($this->dllPath, $symbol, $args);
    }
}

class AvisConsole
{
    private string $dllPath;

    public function __construct(string $dllPath)
    {
        $this->dllPath = $dllPath;
    }

    public function invoke(string $symbol, array $args = []): mixed
    {
        return AvisRuntime::callDll($this->dllPath, $symbol, $args);
    }
}

class AvisRegistry
{
    private string $dllPath;

    public function __construct(string $dllPath)
    {
        $this->dllPath = $dllPath;
    }

    public function invoke(string $symbol, array $args = []): mixed
    {
        return AvisRuntime::callDll($this->dllPath, $symbol, $args);
    }
}

class AvisRedistMods
{
    public object $DLL;
    public string $redistDllDir;

    public AvisAtdl $atdl;
    public AvisCsv $csv;
    public AvisConsole $console;
    public AvisRegistry $registry;

    public function __construct(object $DLL, string $redistDllDir)
    {
        $this->DLL          = $DLL;
        $this->redistDllDir = rtrim($redistDllDir, '\\/');

        $this->atdl     = new AvisAtdl($this->resolveDll('atdl.dll'));
        $this->csv      = new AvisCsv($this->resolveDll('avis_csv.dll'));
        $this->console  = new AvisConsole($this->resolveDll('avis_console.dll'));
        $this->registry = new AvisRegistry($this->resolveDll('avis_reg.dll'));
    }

    public function resolveDll(string $dllFileName): string
    {
        return $this->redistDllDir !== ''
            ? $this->redistDllDir . DIRECTORY_SEPARATOR . $dllFileName
            : $dllFileName;
    }
}
