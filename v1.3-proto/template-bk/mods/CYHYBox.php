<?php
class CYHYBox {
    private static array $reportHistory = [];
    private static int $nextSlotId = 500;
    public static function isReady(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('AvisBox_IsReady()') !== 0;
    }
    /**
    * Displays a wide-char CYHY diagnostic/error report box and tracks it in AvisTracker.
    */
    public static function showReportW(
    AvisFormContext $DLL,
    string $title,
    string $filePath,
    int $lineNum,
    string $message,
    string $stackTrace = ''
    ): int {
        self::recordReport($DLL, $title, $filePath, $lineNum, $message, $stackTrace);
        $escapedTitle = addslashes($title);
        $escapedPath = addslashes($filePath);
        $escapedMsg = addslashes($message);
        $escapedStack = addslashes($stackTrace);
        return (int)$DLL->exec(
        "AvisBox_ShowReportW(\"$escapedTitle\", \"$escapedPath\", $lineNum, \"$escapedMsg\", \"$escapedStack\")"
        );
    }
    /**
    * Displays an ANSI CYHY diagnostic/error report box and tracks it in AvisTracker.
    */
    public static function showReportA(
    AvisFormContext $DLL,
    string $title,
    string $filePath,
    int $lineNum,
    string $message,
    string $stackTrace = ''
    ): int {
        self::recordReport($DLL, $title, $filePath, $lineNum, $message, $stackTrace);
        $escapedTitle = addslashes($title);
        $escapedPath = addslashes($filePath);
        $escapedMsg = addslashes($message);
        $escapedStack = addslashes($stackTrace);
        return (int)$DLL->exec(
        "AvisBox_ShowReportA(\"$escapedTitle\", \"$escapedPath\", $lineNum, \"$escapedMsg\", \"$escapedStack\")"
        );
    }
    /**
    * Captures a PHP Throwable/Exception and routes it directly into the CYHY report box.
    */
    public static function catchException(AvisFormContext $DLL, Throwable $error, string $boxTitle = 'CYHY Runtime Report'): int {
        return self::showReportW(
        $DLL,
        $boxTitle,
        $error->getFile(),
        $error->getLine(),
        $error->getMessage(),
        $error->getTraceAsString()
        );
    }
    /**
    * Registers a custom PHP error handler that intercepts warnings/errors into CYHYBox.
    */
    public static function attachErrorHandler(AvisFormContext $DLL, string $boxTitle = 'CYHY Engine Alert'): void {
        set_error_handler(static function (int $severity, string $errStr, string $errFile, int $errLine) use ($DLL, $boxTitle): bool {
            $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
            $lines = [];
            foreach ($trace as $index => $frame) {
                $func = $frame['function'] ?? 'main';
                $file = $frame['file'] ?? $errFile;
                $line = $frame['line'] ?? $errLine;
                $lines[] = "#{$index
            }
            {$func
        }
        () at {$file
    }
    :{$line
}

";
}

self::showReportW($DLL, $boxTitle, $errFile, $errLine, $errStr, implode("\n", $lines));
return true;
}

);
}

private static function recordReport(
AvisFormContext $DLL,
string $title,
string $filePath,
int $lineNum,
string $message,
string $stackTrace
): void {
    $slotId = self::$nextSlotId++;
    $entry = [
    'slotId' => $slotId,
    'title' => $title,
    'file' => $filePath,
    'line' => $lineNum,
    'message' => $message,
    'trace' => $stackTrace,
    ];
    self::$reportHistory[] = $entry;
    AvisTracker::letEx($DLL, AvisTracker::NS_IDS, $slotId, strlen($message) + 1);
}

public static function getReportHistory(): array {
    return self::$reportHistory;
}

}
