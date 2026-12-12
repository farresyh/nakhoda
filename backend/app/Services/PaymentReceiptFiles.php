<?php

namespace App\Services;

use App\Models\SubscriptionPayment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Private, payment/actor-bound staging. Only the server writes the final object. */
class PaymentReceiptFiles
{
    public const STAGING = 'receipt-uploads';

    public const MAX_BYTES = 5 * 1024 * 1024;

    public const FORMATS = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];

    private function prefix(SubscriptionPayment $payment, int $actor): string
    {
        return "{$payment->organization_id}/{$payment->id}/{$actor}/";
    }

    public function presign(SubscriptionPayment $payment, int $actor, string $extension): array
    {
        $path = self::STAGING.'/'.now('UTC')->toDateString().'/'.$this->prefix($payment, $actor).Str::uuid().'.'.$extension;
        $signed = Storage::disk('r2')->temporaryUploadUrl($path, now()->addMinutes(15));

        return ['upload_url' => $signed['url'], 'headers' => $signed['headers'], 'upload_key' => $path];
    }

    /** Snapshot and validate the bytes once; never point a payment at a reusable PUT URL. */
    public function seal(SubscriptionPayment $payment, int $actor, string $key): string
    {
        abort_unless(preg_match('~\A'.self::STAGING.'/[0-9]{4}-[0-9]{2}-[0-9]{2}/~', $key, $datePrefix), 403, 'Invalid receipt upload.');
        $prefix = $datePrefix[0].$this->prefix($payment, $actor);
        abort_unless(str_starts_with($key, $prefix), 403, 'Invalid receipt upload.');
        $filename = substr($key, strlen($prefix));
        abort_unless(preg_match('/\A([a-f0-9-]{36})\.(pdf|png|jpeg|jpg)\z/', $filename, $parts)
            && Str::isUuid($parts[1]), 422, 'Invalid receipt upload.');

        $disk = Storage::disk('r2');
        if (! $disk->fileExists($key)) {
            throw ValidationException::withMessages(['upload_key' => 'Upload the receipt before attaching it.']);
        }
        $expectedSize = $disk->size($key);
        if ($expectedSize > self::MAX_BYTES) {
            throw ValidationException::withMessages(['upload_key' => 'The receipt must not exceed 5 MB.']);
        }
        $stream = $disk->readStream($key);
        abort_unless(is_resource($stream), 503, 'Receipt storage is unavailable.');
        try {
            $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
        } finally {
            fclose($stream);
        }
        abort_if($bytes === false, 503, 'The uploaded receipt could not be read.');
        if ($bytes === '' || strlen($bytes) !== $expectedSize || strlen($bytes) > self::MAX_BYTES ||
            (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== self::FORMATS[$parts[2]]) {
            throw ValidationException::withMessages(['upload_key' => 'Choose a PDF, PNG or JPEG receipt up to 5 MB.']);
        }

        // Fresh, non-presignable destination per attempt. A stale attempt must
        // never clean up the winner's receipt, even when both use one upload.
        $path = "receipts/{$payment->organization_id}/attached/{$payment->id}/".Str::uuid().'.'.$parts[2];
        abort_unless($disk->put($path, $bytes, [
            'ContentType' => self::FORMATS[$parts[2]], 'ContentDisposition' => 'attachment',
        ]), 503, 'The receipt could not be saved.');

        return $path;
    }

    /** Called only for staging or a private copy known not to have been linked. */
    public function discard(string $unlinkedPath): void
    {
        try {
            if (Storage::disk('r2')->delete($unlinkedPath)) {
                return;
            }
        } catch (Throwable) {
            // Cleanup cannot undo or obscure a committed receipt.
        }
        Log::warning('payment_receipt.unlinked_file_cleanup_failed');
    }
}
