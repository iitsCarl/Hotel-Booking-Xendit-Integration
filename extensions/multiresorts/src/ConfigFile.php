<?php

namespace DevCarl\Extensions\Multiresorts;

use RuntimeException;

/**
 * Constants of config/config.php, replaced in place the way the settings of
 * DevCarl CMS write them: each define() keeps its line and its comment, and
 * the file is replaced at once, never left half written.
 */
final class ConfigFile
{
    /**
     * The text of a config file with new values for its constants. A name
     * that is not a PMS_ constant, or that the file does not define, is left out.
     *
     * @param array<string,string> $values Constant name => value.
     * @param int|null $count Set to the number of constants replaced.
     */
    public static function replace(string $config, array $values, ?int &$count = null): string
    {
        $count = 0;
        foreach ($values as $name => $value) {
            if (!preg_match('/^PMS_[A-Z0-9_]+$/', (string) $name)) {
                continue;
            }
            $pattern = '/^(\s*)define\(\s*(["\'])' . $name . '\2\s*,.*?\);\s*(\/\/[^\r\n]*)?\s*(?=\r?\n\s*define\(|\z)/msi';
            $replacement = "define('" . $name . "', " . var_export((string) $value, true) . ');';
            $updated = preg_replace_callback($pattern, static function (array $matches) use ($replacement): string {
                $comment = trim((string) ($matches[3] ?? ''));
                return $matches[1] . $replacement . ($comment !== '' ? ' ' . $comment : '');
            }, $config, 1, $replaced);
            if ($updated !== null && $replaced === 1) {
                $config = $updated;
                $count++;
            }
        }

        return $config;
    }

    /**
     * The value a config file gives a constant, read without running the file:
     * null when it does not define it as a string.
     */
    public static function value(string $config, string $name): ?string
    {
        if (!preg_match('/^PMS_[A-Z0-9_]+$/', $name)
            || !preg_match('/^\s*define\(\s*(["\'])' . $name . '\1\s*,\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")\s*\)/mi', $config, $matches)) {
            return null;
        }
        if (isset($matches[3])) {
            return stripcslashes($matches[3]);
        }

        return strtr($matches[2], ['\\\\' => '\\', "\\'" => "'"]);
    }

    /**
     * Writes the config file through a temporary file renamed over it.
     *
     * @throws RuntimeException config_not_writable
     */
    public static function write(string $file, string $config): void
    {
        $temporary = tempnam(dirname($file), '.pms-');
        if ($temporary === false || file_put_contents($temporary, $config, LOCK_EX) === false || !chmod($temporary, 0640) || !rename($temporary, $file)) {
            if ($temporary !== false && is_file($temporary)) {
                unlink($temporary);
            }
            throw new RuntimeException('config_not_writable');
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($file, true);
        }
    }
}
