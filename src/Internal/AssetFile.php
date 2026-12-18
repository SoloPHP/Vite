<?php

declare(strict_types=1);

namespace Solo\Vite\Internal;

use Solo\Vite\Exception\ViteException;

/**
 * Reads the hot file or the manifest. A missing file is normal, an unreadable one is an error.
 *
 * @internal
 */
final class AssetFile
{
    /** The file's contents, or its streaming hash when an algorithm is given. */
    public static function read(string $path, string $description, ?string $hashAlgorithm = null): ?string
    {
        // A file can disappear during link resolution as well as during the read.
        $cause = '';
        set_error_handler(static function (int $type, string $message) use (&$cause): bool {
            $cause = ': ' . preg_replace('/^(?:readlink|file_get_contents|hash_file)\(.*?\): /', '', $message);
            return true;
        }, E_WARNING);
        try {
            self::refreshPath($path);
            $result = null;
            if (is_file($path)) {
                $result = $hashAlgorithm === null ? file_get_contents($path) : hash_file($hashAlgorithm, $path);
            }
        } finally {
            restore_error_handler();
        }

        if ($result !== false && $cause === '') {
            return $result;
        }

        // A restarting dev server can remove the hot file between the check and the
        // read, then recreate it before file_exists() runs.
        if (str_ends_with($cause, 'No such file or directory') || ($result === false && !file_exists($path))) {
            return null;
        }

        throw new ViteException("Cannot read $description $path$cause");
    }

    private static function refreshPath(string $path): void
    {
        // A permitted file can have parents outside open_basedir. PHP normally disables
        // the realpath cache here, but entries can survive a runtime change to this setting.
        if (ini_get('open_basedir') !== '') {
            clearstatcache(true);
            return;
        }

        // The local file wrapper caches the absolute filesystem path, even for file:// URLs.
        $path = (string) preg_replace('~^file://(?:localhost)?(?=/)~i', '', $path);
        $pending = [self::absolutePath($path)];
        $links = [];

        while ($pending !== []) {
            $path = array_pop($pending);
            clearstatcache(true, $path);
            $parent = dirname($path);
            $directory = realpath($parent);
            if ($parent !== $path && $directory !== $parent) {
                $pending[] = $parent;
            }

            // A fixed link can point to another link that the deploy replaces. PHP caches
            // both names. Identify each link by its containing directory to stop cycles.
            if ($directory === false || !is_link($path)) {
                continue;
            }

            $link = $directory . DIRECTORY_SEPARATOR . basename($path);
            if (!isset($links[$link])) {
                $links[$link] = true;
                $target = readlink($path);
                if ($target !== false) {
                    $pending[] = self::absolutePath($target, $directory);
                }
            }
        }
    }

    private static function absolutePath(string $path, ?string $directory = null): string
    {
        if (str_starts_with($path, DIRECTORY_SEPARATOR) || str_contains($path, ':')) {
            return $path;
        }

        return ($directory ?? getcwd()) . DIRECTORY_SEPARATOR . $path;
    }
}
