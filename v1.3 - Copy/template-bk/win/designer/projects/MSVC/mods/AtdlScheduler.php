<?php
class AtdlScheduler {
    // -------------------------------------------------------------------------
    // 4. Win32 Fiber Cooperative Scheduling (6 Exports)
    // -------------------------------------------------------------------------
    public static function convertThreadToFiber(AvisFormContext $DLL): int {
        Atdl::ensureInitialized($DLL);
        $slotId = (int)$DLL->exec('Atdl_ConvertThreadToFiber()');
        if ($slotId > 0) {
            Atdl::trackSlot($DLL, $slotId, Atdl::OBJ_FIBER, 'PrimaryFiber', 0);
        }
        return $slotId;
    }
    public static function convertFiberToThread(AvisFormContext $DLL): bool {
        return (int)$DLL->exec('Atdl_ConvertFiberToThread()') !== 0;
    }
    public static function createFiber(
    AvisFormContext $DLL,
    string $fiberName,
    string $payload = '',
    int $stackSize = 0
    ): int {
        Atdl::ensureInitialized($DLL);
        $eName = addslashes($fiberName);
        $ePayload = addslashes($payload);
        $slotId = (int)$DLL->exec(
        "Atdl_CreateFiberW($stackSize, \"$eName\", \"$ePayload\")"
        );
        if ($slotId > 0) {
            Atdl::trackSlot($DLL, $slotId, Atdl::OBJ_FIBER, $fiberName, 0);
        }
        return $slotId;
    }
    public static function switchToFiber(AvisFormContext $DLL, int $fiberSlotId): bool {
        return (int)$DLL->exec("Atdl_SwitchToFiber($fiberSlotId)") !== 0;
    }
    public static function deleteFiber(AvisFormContext $DLL, int $fiberSlotId): void {
        Atdl::untrackSlot($DLL, $fiberSlotId);
        $DLL->exec("Atdl_DeleteFiber($fiberSlotId)");
    }
    public static function getCurrentFiberSlot(AvisFormContext $DLL): int {
        return (int)$DLL->exec('Atdl_GetCurrentFiberSlot()');
    }
    // -------------------------------------------------------------------------
    // 5. Timeouts, Watchdogs & Slot Inspection (8 Exports)
    // -------------------------------------------------------------------------
    public static function createTimeout(
    AvisFormContext $DLL,
    int $timeoutMs,
    bool $autoTerminateTarget = true,
    int $targetSlotId = 0
    ): int {
        Atdl::ensureInitialized($DLL);
        $autoFlag = $autoTerminateTarget ? 1 : 0;
        $slotId = (int)$DLL->exec(
        "Atdl_CreateTimeout($timeoutMs, $autoFlag, $targetSlotId)"
        );
        if ($slotId > 0) {
            Atdl::trackSlot($DLL, $slotId, Atdl::OBJ_TIMER, 'timer->' . $targetSlotId, $timeoutMs);
        }
        return $slotId;
    }
    public static function resetTimeout(AvisFormContext $DLL, int $timerSlotId, int $newTimeoutMs = 0): bool {
        return (int)$DLL->exec("Atdl_ResetTimeout($timerSlotId, $newTimeoutMs)") !== 0;
    }
    public static function isTimedOut(AvisFormContext $DLL, int $slotId): bool {
        return (int)$DLL->exec("Atdl_IsTimedOut($slotId)") !== 0;
    }
    /**
    * Sweeps all active processes, worker threads, and watchdog timers.
    */
    public static function sweepTimeouts(AvisFormContext $DLL): int {
        if (!Atdl::isInitialized()) {
            return 0;
        }
        return (int)$DLL->exec('Atdl_SweepTimeouts()');
    }
    public static function getSlotRecord(AvisFormContext $DLL, int $slotId, mixed $outRecordPtr): bool {
        return (int)$DLL->exec("Atdl_GetSlotRecord($slotId, $outRecordPtr)") !== 0;
    }
    public static function getSlotOutput(AvisFormContext $DLL, int $slotId, int $maxChars = 16384): string {
        return (string)$DLL->exec("Atdl_GetSlotOutputW($slotId, $maxChars)");
    }
    public static function getActiveCount(AvisFormContext $DLL): int {
        return (int)$DLL->exec('Atdl_GetActiveCount()');
    }
    public static function releaseSlot(AvisFormContext $DLL, int $slotId): void {
        Atdl::untrackSlot($DLL, $slotId);
        $DLL->exec("Atdl_ReleaseSlot($slotId)");
    }
    // -------------------------------------------------------------------------
    // High-Level Threaded Task & Form_Tick Polling Helpers
    // -------------------------------------------------------------------------
    /**
    * Launches a command on an MTA worker thread paired with a watchdog timer slot.
    */
    public static function runThreadedTask(
    AvisFormContext $DLL,
    string $commandLine,
    int $timeoutMs = 15000,
    ?string $workDir = null
    ): array {
        $workerSlot = Atdl::createWorkerThread($DLL, $commandLine, $workDir, Atdl::APT_MTA, $timeoutMs);
        $timerSlot = ($workerSlot > 0 && $timeoutMs > 0)
        ? self::createTimeout($DLL, $timeoutMs, true, $workerSlot)
        : 0;
        return [
        'workerSlot' => $workerSlot,
        'timerSlot' => $timerSlot,
        ];
    }
    /**
    * Non-blocking poll for Form_Tick() that sweeps timeouts, gathers finished output,
    * and releases completed/timed-out slots automatically.
    */
    public static function pollCompleted(AvisFormContext $DLL, bool $autoRelease = true): array {
        $slots = Atdl::getTrackedSlots();
        if (!Atdl::isInitialized() || empty($slots)) {
            return [];
        }
        self::sweepTimeouts($DLL);
        $finished = [];
        foreach ($slots as $slotId => $meta) {
            if ($meta['objType'] === Atdl::OBJ_FIBER || $meta['objType'] === Atdl::OBJ_APARTMENT) {
                continue;
            }
            $state = Atdl::waitSlot($DLL, (int)$slotId, 0);
            if (
            $state === Atdl::STATE_COMPLETED ||
            $state === Atdl::STATE_TIMEOUT ||
            $state === Atdl::STATE_TERMINATED ||
            $state === Atdl::STATE_ERROR
            ) {
                $output = self::getSlotOutput($DLL, (int)$slotId);
                $finished[] = [
                'slotId' => (int)$slotId,
                'objType' => $meta['objType'],
                'label' => $meta['label'],
                'state' => $state,
                'output' => $output,
                ];
                if ($autoRelease) {
                    self::releaseSlot($DLL, (int)$slotId);
                }
            }
        }
        return $finished;
    }
}
