<?php

namespace App\Console\Commands;

use App\Services\PaymentReceiptFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class PruneReceiptUploads extends Command
{
    protected $signature = 'receipts:prune-uploads';

    protected $description = 'Remove abandoned staged receipt uploads; finalized receipts are outside this namespace.';

    public function handle(): int
    {
        $disk = Storage::disk('r2');
        $driver = $disk->getDriver();
        $root = PaymentReceiptFiles::STAGING;
        // Day-partitioned namespace: enumerate only date prefixes, then stream
        // files from expired partitions. Never list or delete final receipts.
        $cutoff = now('UTC')->subDay()->toDateString();
        $count = 0;
        foreach ($driver->listContents($root) as $partition) {
            if (! $partition->isDir() || ! preg_match('~\\A'.$root.'/([0-9]{4}-[0-9]{2}-[0-9]{2})\\z~', $partition->path(), $date)
                || $date[1] >= $cutoff) {
                continue;
            }
            foreach ($driver->listContents($partition->path(), true) as $entry) {
                if (! $entry->isFile()) {
                    continue;
                }
                if (! $disk->delete($entry->path())) {
                    throw new RuntimeException('Could not remove an expired receipt upload.');
                }
                if (++$count >= 500) {
                    break 2;
                }
            }
        }
        $this->info("Removed {$count} expired receipt upload(s).");

        return self::SUCCESS;
    }
}
