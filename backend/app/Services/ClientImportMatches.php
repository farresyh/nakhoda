<?php

namespace App\Services;

use App\Models\ClientRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** ADR-083 / ADR-107: same owned match for the preview and the import write. */
final class ClientImportMatches
{
    public const BATCH_SIZE = 500;

    /** @return Collection<int, ClientRecord> */
    public function find(User $user, array $identifiers, bool $ownOnly = false): Collection
    {
        $identifiers = array_values(array_unique(array_filter(
            array_map(static fn (mixed $value): string => is_string($value) ? trim($value) : '', $identifiers),
            static fn (string $value): bool => $value !== '',
        )));
        if ($identifiers === []) {
            return new Collection;
        }

        $candidate = ClientRecord::query()->visibleTo($user);
        if ($ownOnly) {
            $candidate->where('client_records.created_by', $user->id);
        }
        // Existing records are not rewritten. Match the same trimmed identity
        // as the file/submit path even for historical rows with whitespace.
        $normalized = $candidate->getConnection()->getDriverName() === 'pgsql'
            ? 'btrim(ic_number, chr(32) || chr(9) || chr(10) || chr(13) || chr(11))'
            : 'trim(ic_number, char(32, 9, 10, 13, 11))';

        $preferredIds = $candidate
            ->whereIn(DB::raw($normalized), $identifiers)
            ->selectRaw('coalesce(max(case when created_by = ? then id end), max(id)) as id', [$user->id])
            ->groupByRaw($normalized)
            ->toBase();

        // At most one match per submitted identifier, including accounts that
        // have intentionally imported the same identifier more than once.
        return ClientRecord::query()->whereIn('id', $preferredIds)
            ->orderBy('id')->get(['id', 'created_by', 'client_name', 'ic_number']);
    }
}
