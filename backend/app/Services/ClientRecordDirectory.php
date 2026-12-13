<?php

namespace App\Services;

use App\Models\ClientRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** ADR-107: legacy and paged clients use the same scoped search. */
final class ClientRecordDirectory
{
    public const PAGE_SIZES = [10, 25, 50];

    public const SORT_FIELDS = ['id', 'date', 'client_name', 'monthly_sen', 'payment_status', 'policy_status', 'owner'];

    public function legacy(User $user, array $filters): array
    {
        return ['client_records' => $this->ordered($this->search($user, $filters), 'date', 'desc')->get()];
    }

    public function page(User $user, array $filters, string $sort, string $direction, int $page, int $perPage): array
    {
        $results = $this->ordered($this->search($user, $filters), $sort, $direction)
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'client_records' => $results->items(),
            'directory' => [
                'page' => $results->currentPage(),
                'per_page' => $results->perPage(),
                'last_page' => $results->lastPage(),
                'total' => $results->total(),
            ],
        ];
    }

    private function search(User $user, array $filters): Builder
    {
        $query = ClientRecord::query()->visibleTo($user)->with('creator:id,name');

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $like = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $match) use ($like) {
                foreach (['client_name', 'ic_number', 'certificate_number', 'phone_number'] as $column) {
                    $match->orWhereRaw("lower(client_records.{$column}) LIKE lower(?) ESCAPE '!'", [$like]);
                }
            });
        }

        foreach (['policy_status', 'payment_status'] as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where("client_records.{$field}", $filters[$field]);
            }
        }

        return $query;
    }

    private function ordered(Builder $query, string $sort, string $direction): Builder
    {
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        if ($sort === 'owner') {
            $query->leftJoin('users as client_owner', 'client_owner.id', '=', 'client_records.created_by')
                ->select('client_records.*');
        }

        // Fixed expressions only; NULLS LAST matches the previous table on
        // both sort directions. Stable tie-breaks avoid moving equal rows.
        $column = match ($sort) {
            'owner' => 'lower(client_owner.name)',
            'client_name' => 'lower(client_records.client_name)',
            'monthly_sen' => 'client_records.monthly_sen',
            'policy_status' => 'client_records.policy_status',
            'payment_status' => 'client_records.payment_status',
            'id' => 'client_records.id',
            default => 'client_records.date',
        };

        $query->orderByRaw("{$column} {$direction} NULLS LAST");
        if ($sort !== 'id') {
            $query->orderByDesc('client_records.created_at')->orderByDesc('client_records.id');
        }

        return $query;
    }
}
