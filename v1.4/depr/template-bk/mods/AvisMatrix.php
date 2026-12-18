<?php
class AvisMatrix {
    public const HI_ROOT = 0x4156495300010000;
    public const HI_STORAGE = 0x4156495300020000;
    public const HI_UI = 0x4156495300030000;
    public const HI_MSVC = 0x4156495300040000;
    public const HI_KERNEL = 0x4156495300050000;
    public const HI_WEB = 0x4156495300060000;
    private static array $matrix = [];
    private static int $loCounter = 0x1000;
    private static array $stats = [
    'totalAllocated' => 0,
    'activeNodes' => 0,
    'mutations' => 0,
    'statQueries' => 0,
    ];
    /**
    * Allocates a Hi-Low 128-bit GUID address backed by AvisTracker and registers it in the matrix.
    */
    public static function bindGuid(
    AvisFormContext $DLL,
    int $hiWord,
    string $namespace,
    string $alias,
    array $meta = []
    ): array {
        $loWord = ++self::$loCounter;
        $guidHex = sprintf('%016X-%016X', $hiWord, $loWord);
        $trackerHandle = 0;
        if (class_exists('AvisTracker')) {
            $trackerHandle = AvisTracker::letEx($DLL, $namespace, $loWord, 128);
            $payload = json_encode([
            'guid' => $guidHex,
            'alias' => $alias,
            'meta' => $meta,
            ], JSON_UNESCAPED_SLASHES);
            AvisTracker::setEx($DLL, $namespace, $loWord, '"' . addslashes($payload) . '"', strlen($payload) + 1);
        }
        $node = [
        'guid' => $guidHex,
        'hi' => $hiWord,
        'lo' => $loWord,
        'namespace' => $namespace,
        'alias' => $alias,
        'trackerHandle' => $trackerHandle,
        'meta' => $meta,
        'hits' => 1,
        'state' => 'ACTIVE',
        ];
        self::$matrix[$guidHex] = $node;
        self::$stats['totalAllocated']++;
        self::$stats['activeNodes']++;
        return $node;
    }
    /**
    * Updates metadata or state for an existing Hi-Low GUID address.
    */
    public static function mutateGuid(
    AvisFormContext $DLL,
    string $guidHex,
    array $patchMeta = [],
    string $newState = 'ACTIVE'
    ): ?array {
        if (!isset(self::$matrix[$guidHex])) {
            return null;
        }
        $node = &self::$matrix[$guidHex];
        $node['meta'] = array_merge($node['meta'], $patchMeta);
        $node['state'] = $newState;
        $node['hits']++;
        self::$stats['mutations']++;
        if (class_exists('AvisTracker')) {
            $payload = json_encode([
            'guid' => $guidHex,
            'alias' => $node['alias'],
            'state' => $newState,
            'meta' => $node['meta'],
            ], JSON_UNESCAPED_SLASHES);
            AvisTracker::setEx($DLL, $node['namespace'], $node['lo'], '"' . addslashes($payload) . '"', strlen($payload) + 1);
        }
        return $node;
    }
    /**
    * Releases a Hi-Low GUID address from the matrix and AvisTracker.
    */
    public static function releaseGuid(AvisFormContext $DLL, string $guidHex): bool {
        if (!isset(self::$matrix[$guidHex])) {
            return false;
        }
        $node = self::$matrix[$guidHex];
        if (class_exists('AvisTracker')) {
            AvisTracker::delEx($DLL, $node['namespace'], $node['lo']);
        }
        unset(self::$matrix[$guidHex]);
        if (self::$stats['activeNodes'] > 0) {
            self::$stats['activeNodes']--;
        }
        return true;
    }
    public static function resolveByAlias(string $alias): ?array {
        foreach (self::$matrix as $node) {
            if ($node['alias'] === $alias) {
                return $node;
            }
        }
        return null;
    }
    public static function getNode(string $guidHex): ?array {
        return self::$matrix[$guidHex] ?? null;
    }
    /**
    * Returns live telemetry & statistics across all Hi-Low GUID trackers.
    */
    public static function statTrackers(AvisFormContext $DLL): array {
        self::$stats['statQueries']++;
        $byNamespace = [];
        foreach (self::$matrix as $node) {
            $ns = $node['namespace'];
            $byNamespace[$ns] = ($byNamespace[$ns] ?? 0) + 1;
        }
        return [
        'rootLinked' => class_exists('AvisTracker') ? AvisTracker::isRootLinked($DLL) : false,
        'totalAllocated' => self::$stats['totalAllocated'],
        'activeNodes' => self::$stats['activeNodes'],
        'mutations' => self::$stats['mutations'],
        'statQueries' => self::$stats['statQueries'],
        'byNamespace' => $byNamespace,
        'atdlActive' => class_exists('AtdlScheduler') ? AtdlScheduler::getActiveCount($DLL) : 0,
        'ws2Transfers' => class_exists('AvisWs2') ? count(AvisWs2::getActiveTransfers()) : 0,
        'nodes' => self::$matrix,
        ];
    }
    public static function clearAll(AvisFormContext $DLL): void {
        foreach (array_keys(self::$matrix) as $guidHex) {
            self::releaseGuid($DLL, $guidHex);
        }
    }
}
