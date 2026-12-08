<?php

namespace App\Support\Dev;

use Illuminate\Support\Carbon;

/**
 * Exclusive-create writer for local QA credentials files (same rules as dev:provision-qa-accounts):
 * .json only, never inside the public web root, never overwrites, owner-only mode where the OS honours it.
 */
final class CredentialsFile
{
    /** Null when a new file may be created at the path; otherwise the reason for refusing. Writes nothing. */
    public static function refusalReason(string $path): ?string
    {
        if (! str_ends_with(strtolower($path), '.json')) {
            return 'Refusing to run: the credentials file must be a .json file.';
        }

        if (self::insidePublicRoot($path)) {
            return 'Refusing to run: the credentials file must not be inside the public web root.';
        }

        if (file_exists($path)) {
            return "Refusing to run: credentials file already exists and will not be overwritten: {$path}";
        }

        return null;
    }

    /**
     * Creates the file exclusively. Returns null on success, otherwise the error message (nothing is left behind).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function create(string $path, array $payload): ?string
    {
        if ($reason = self::refusalReason($path)) {
            return $reason;
        }

        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true)) {
            return "Cannot create directory for the credentials file: {$dir}";
        }

        // Re-check now that the directory exists (symlinks resolve) and right before the file is created.
        if (self::insidePublicRoot($path)) {
            return 'Refusing to run: the credentials file must not be inside the public web root.';
        }

        $content = json_encode($payload + ['created_at' => Carbon::now()->toIso8601String()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

        $handle = @fopen($path, 'x'); // Exclusive create: never overwrite.
        if ($handle === false) {
            return "Cannot create the credentials file: {$path}";
        }
        $written = fwrite($handle, $content);
        fclose($handle);
        if ($written !== strlen($content)) {
            @unlink($path);

            return "Could not write the full credentials file: {$path}";
        }
        @chmod($path, 0600);

        return null;
    }

    /**
     * True when the path is (or would be) under public_path(). A folder that does not exist yet is resolved through
     * its nearest existing parent; a path with "." or ".." segments in the missing part is treated as unsafe.
     */
    private static function insidePublicRoot(string $path): bool
    {
        $publicRoot = realpath(public_path());
        if ($publicRoot === false) {
            return false;
        }

        $dir = dirname($path);
        $missing = [];
        while (($resolved = realpath($dir)) === false) {
            $parent = dirname($dir);
            if ($parent === $dir) {
                return true; // Nothing resolvable: refuse.
            }
            $missing[] = basename($dir);
            $dir = $parent;
        }

        if (array_intersect($missing, ['.', '..', '']) !== []) {
            return true;
        }

        return str_starts_with(strtolower($resolved.DIRECTORY_SEPARATOR), strtolower($publicRoot.DIRECTORY_SEPARATOR));
    }
}
