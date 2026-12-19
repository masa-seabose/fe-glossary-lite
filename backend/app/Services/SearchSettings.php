<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SearchSettings
{
    private const DEFAULT_TIMEOUT_SECONDS = 40;

    public function strategy(): string
    {
        $value = DB::table('search_settings')->where('id', 1)->value('strategy') ?? config('search.strategy', 'baseline');
        return in_array($value, ['baseline', 'triple'], true) ? $value : 'baseline';
    }

    public function timeout(): int
    {
        $value = DB::table('search_settings')->where('id', 1)->value('timeout_seconds');

        return $value === null ? self::DEFAULT_TIMEOUT_SECONDS : (int) $value;
    }

    public function details(): array
    {
        $record = DB::table('search_settings')->where('id', 1)->first();
        return ['strategy' => $this->strategy(), 'timeout_seconds' => $record?->timeout_seconds === null ? self::DEFAULT_TIMEOUT_SECONDS : (int) $record->timeout_seconds, 'saved' => $record !== null, 'updated_at' => $record?->updated_at];
    }

    public function save(string $strategy, int $userId, ?int $timeout = null): array
    {
        DB::transaction(function () use ($strategy, $userId, $timeout) {
            DB::table('search_settings')->insertOrIgnore([
                'id' => 1, 'strategy' => $strategy, 'updated_by' => $userId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('search_settings')->where('id', 1)->update(($timeout === null ? [] : ['timeout_seconds' => $timeout]) + [
                'strategy' => $strategy, 'updated_by' => $userId, 'updated_at' => now(),
            ]);
        });
        return $this->details();
    }
}
