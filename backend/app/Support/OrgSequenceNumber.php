<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Generates organization-scoped human reference numbers (e.g. FRD-00001,
 * STL-00001) safely across deletions and concurrent requests.
 */
final class OrgSequenceNumber
{
    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  Closure(string): TModel  $createCallback
     * @return TModel
     */
    public static function createWithNextNumber(
        string $modelClass,
        int $organizationId,
        string $column,
        string $prefix,
        Closure $createCallback,
        int $maxAttempts = 5,
    ): Model {
        $attempt = 0;

        while (true) {
            $attempt++;
            $number = self::nextNumber($modelClass, $organizationId, $column, $prefix, $attempt - 1);

            try {
                // Inner transaction creates a SAVEPOINT when already inside an
                // outer DB::transaction so a unique violation rolls back only
                // the failed insert on PostgreSQL rather than aborting the
                // outer transaction (SQLSTATE 25P02).
                return DB::transaction(fn () => $createCallback($number));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= $maxAttempts) {
                    throw $e;
                }
            }
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    public static function nextNumber(
        string $modelClass,
        int $organizationId,
        string $column,
        string $prefix,
        int $offset = 0,
    ): string {
        $latest = $modelClass::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->orderByRaw("LENGTH({$column}) DESC, {$column} DESC")
            ->value($column);

        $maxSequence = 0;
        if (is_string($latest) && preg_match('/(\d+)$/', $latest, $matches) === 1) {
            $maxSequence = (int) $matches[1];
        }

        return sprintf('%s-%05d', $prefix, $maxSequence + 1 + $offset);
    }
}
