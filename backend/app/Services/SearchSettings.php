<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SearchSettings
{
    public function strategy(): string
    {
        $value = DB::table('search_settings')->where('id', 1)->value('strategy') ?? config('search.strategy', 'baseline');
        return in_array($value, ['baseline', 'triple'], true) ? $value : 'baseline';
    }

    public function details(): array
    {
        $record = DB::table('search_settings')->where('id', 1)->first();
        return ['strategy' => $this->strategy(), 'saved' => $record !== null, 'updated_at' => $record?->updated_at];
    }

    public function save(string $strategy, int $userId): array
    {
        DB::transaction(function () use ($strategy, $userId) {
            DB::table('search_settings')->insertOrIgnore([
                'id' => 1, 'strategy' => $strategy, 'updated_by' => $userId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('search_settings')->where('id', 1)->update([
                'strategy' => $strategy, 'updated_by' => $userId, 'updated_at' => now(),
            ]);
        });
        return $this->details();
    }
}
