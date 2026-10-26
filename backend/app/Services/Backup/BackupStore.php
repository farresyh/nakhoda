<?php

namespace App\Services\Backup;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use RuntimeException;
use Throwable;

/**
 * ADR-099 — the only writer of a backup artifact. It is constructed with a disk instance
 * built `throw => true` (see AppServiceProvider) because the shared `r2` disk is
 * `'throw' => false, 'report' => false`, which is how a failed upload used to report
 * success. Every method is a domain verb, not a re-declaration of the filesystem API.
 */
final class BackupStore
{
    public function __construct(
        private Filesystem $disk,
        private BackupPath $paths,
    ) {}

    /**
     * Upload a dump and prove the stored object is the dump: the service validates the
     * body against Content-MD5 in transit, and the readback byte count must equal the
     * local byte count. Returns the verified size.
     *
     * This is fault detection, not tamper detection — an actor holding the R2 key can
     * rewrite both the object and its metadata. The drill proves content equality where
     * the bytes are read anyway (ADR-099 decision 3).
     */
    public function store(string $key, string $localPath): int
    {
        clearstatcache(true, $localPath);
        $bytes = is_file($localPath) ? filesize($localPath) : false;

        if ($bytes === false || $bytes <= 0) {
            throw new RuntimeException('source dump is missing or empty: '.$localPath);
        }

        $handle = @fopen($localPath, 'rb');

        if (! is_resource($handle)) {
            throw new RuntimeException('source dump could not be opened for reading: '.$localPath);
        }

        try {
            $this->disk->put($key, $handle, ['add_content_md5' => true]);
        } catch (Throwable $e) {
            throw new RuntimeException('upload failed: '.$e->getMessage(), 0, $e);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        // A readback that disagrees with the local byte count means the object is not
        // the dump, whatever the upload call claimed.
        $remote = (int) $this->disk->size($key);

        if ($remote !== $bytes) {
            throw new RuntimeException("stored object is {$remote} bytes, the dump is {$bytes}");
        }

        return $bytes;
    }

    public function putJson(string $key, array $data): void
    {
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encoded === false) {
            throw new RuntimeException('manifest could not be encoded for '.$key);
        }

        $this->disk->put($key, $encoded."\n");
    }

    public function exists(string $key): bool
    {
        return (bool) $this->disk->exists($key);
    }

    /**
     * Every dump-shaped object in a namespace, with the size the store can confirm and
     * the timestamp parsed from its own name. A listed object that cannot be sized is an
     * operational defect and raises, rather than being silently skipped.
     *
     * @return array<int, array{key: string, bytes: int, storedAt: ?CarbonImmutable}>
     */
    public function artifacts(string $namespace): array
    {
        $artifacts = [];

        foreach ($this->disk->files($namespace) as $key) {
            if (! str_ends_with($key, '.dump')) {
                continue;
            }

            $artifacts[] = [
                'key' => $key,
                'bytes' => (int) $this->disk->size($key),
                'storedAt' => $this->paths->storedAt($key),
            ];
        }

        return $artifacts;
    }

    public function delete(string $key): void
    {
        if (! $this->disk->delete($key)) {
            throw new RuntimeException('delete returned false for '.$key);
        }
    }
}
