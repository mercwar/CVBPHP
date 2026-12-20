<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CvbTreeNode.php';

class CvbCtagsHydrator
{
    /**
     * Parses a file and returns child CvbTreeNode symbols (classes, functions, methods, INI blocks).
     *
     * @return array<int, CvbTreeNode>
     */
    public static function extractSymbols(string $filePath): array
    {
        if (!is_file($filePath)) {
            return [];
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === 'php' || $ext === 'avis') {
            return self::extractPhpTokens($filePath);
        }
        if ($ext === 'ini' || $ext === 'dat') {
            return self::extractIniSections($filePath);
        }
        if ($ext === 'json' || $ext === 'cvbf') {
            return self::extractJsonKeys($filePath);
        }

        return [];
    }

    /**
     * @return array<int, CvbTreeNode>
     */
    private static function extractPhpTokens(string $filePath): array
    {
        $code = (string) @file_get_contents($filePath);
        if ($code === '') {
            return [];
        }

        $tokens       = @token_get_all($code);
        $nodes        = [];
        $currentClass = null;
        $braceDepth   = 0;
        $classDepth   = -1;
        $count        = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];

            if ($tok === '{') {
                $braceDepth++;
                continue;
            }
            if ($tok === '}') {
                $braceDepth--;
                if ($currentClass !== null && $braceDepth <= $classDepth) {
                    $currentClass = null;
                    $classDepth   = -1;
                }
                continue;
            }

            if (!is_array($tok)) {
                continue;
            }

            [$id, $text, $line] = $tok;

            if ($id === T_CLASS || $id === T_INTERFACE || $id === T_TRAIT) {
                $name = self::findNextStringToken($tokens, $i + 1, $count);
                if ($name !== '') {
                    $clsNode = new CvbTreeNode(
                        $filePath . '::class::' . $name,
                        "[C] {$name} (:{$line})",
                        CvbTreeNode::KIND_CLASS,
                        $filePath,
                        $line,
                        ['symbol' => $name]
                    );
                    $nodes[]      = $clsNode;
                    $currentClass = $clsNode;
                    $classDepth   = $braceDepth;
                }
            } elseif ($id === T_FUNCTION) {
                $name = self::findNextStringToken($tokens, $i + 1, $count);
                if ($name !== '') {
                    $prefix  = ($currentClass !== null) ? '[M]' : '[f]';
                    $fnNode  = new CvbTreeNode(
                        $filePath . '::fn::' . $name . '@' . $line,
                        "{$prefix} {$name}() (:{$line})",
                        CvbTreeNode::KIND_FUNCTION,
                        $filePath,
                        $line,
                        ['symbol' => $name]
                    );

                    if ($currentClass !== null) {
                        $currentClass->addChild($fnNode);
                    } else {
                        $nodes[] = $fnNode;
                    }
                }
            }
        }

        return $nodes;
    }

    /**
     * @return array<int, CvbTreeNode>
     */
    private static function extractIniSections(string $filePath): array
    {
        $lines = @file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }

        $nodes = [];
        foreach ($lines as $idx => $line) {
            $trim = trim($line);
            if ($trim !== '' && $trim[0] === '[' && str_ends_with($trim, ']')) {
                $sec     = trim(substr($trim, 1, -1));
                $lineNum = $idx + 1;
                $nodes[] = new CvbTreeNode(
                    $filePath . '::ini::' . $sec,
                    "[{$sec}] (:{$lineNum})",
                    CvbTreeNode::KIND_PROPERTY,
                    $filePath,
                    $lineNum,
                    ['section' => $sec]
                );
            }
        }

        return $nodes;
    }

    /**
     * @return array<int, CvbTreeNode>
     */
    private static function extractJsonKeys(string $filePath): array
    {
        $decoded = json_decode((string) @file_get_contents($filePath), true);
        if (!is_array($decoded)) {
            return [];
        }

        $nodes = [];
        foreach (array_keys($decoded) as $k) {
            $nodes[] = new CvbTreeNode(
                $filePath . '::json::' . $k,
                "{$k} {}",
                CvbTreeNode::KIND_PROPERTY,
                $filePath,
                1,
                ['key' => (string) $k]
            );
        }

        return $nodes;
    }

    /**
     * @param array<int, mixed> $tokens
     */
    private static function findNextStringToken(array $tokens, int $start, int $count): string
    {
        for ($j = $start; $j < $count; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && $t[0] === T_STRING) {
                return (string) $t[1];
            }
            if ($t === '(' || $t === '{' || $t === ';') {
                break;
            }
        }
        return '';
    }
}
