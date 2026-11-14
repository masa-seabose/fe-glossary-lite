<?php

namespace Database\Seeders;

use App\Models\Term;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TermSeeder extends Seeder
{
    public function run(): void
    {
        $rows = json_decode(file_get_contents(base_path('../data/terms.json')), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($rows) {
            $created = [];
            foreach ($rows as $row) {
                $attributes = $row;
                unset($attributes['id'], $attributes['related']);
                $term = Term::firstOrCreate(['slug' => $row['id']], $attributes);
                if ($term->wasRecentlyCreated) {
                    $created[] = $row['id'];
                }
            }
            foreach ($rows as $row) {
                if (in_array($row['id'], $created, true)) {
                    Term::where('slug', $row['id'])->firstOrFail()->relatedTerms()->sync(
                        Term::whereIn('slug', $row['related'])->pluck('id')
                    );
                }
            }
        });
    }
}
