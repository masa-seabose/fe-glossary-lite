<?php

namespace App\Services;

use App\Models\Term;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TermSearch
{
    public function search(string $query, ?string $category = null): array
    {
        $terms = Term::query()->with(['relatedTerms' => fn ($q) => $q->when(!config('search.include_drafts'), fn ($q) => $q->where('status', 'published'))->orderBy('reading')])->when($category, fn ($q) => $q->where('category', $category))->when(!config('search.include_drafts'), fn ($q) => $q->where('status', 'published'))->get();
        $normalize = fn (string $value) => mb_strtolower(mb_convert_kana(trim($value), 'asKV', 'UTF-8'));
        $needle = $normalize($query);
        $ranked = [];
        foreach ($terms as $term) {
            $names = array_merge([$term->name, $term->reading, $term->english], $term->aliases);
            $exact = collect($names)->contains(fn ($name) => $normalize($name) === $needle);
            $score = $exact ? 1000 : 0;
            foreach (array_merge($names, $term->keywords) as $word) {
                $word = $normalize($word);
                if ($word !== '' && (str_contains($needle, $word) || str_contains($word, $needle))) {
                    $score += 10;
                }
            }
            if (str_contains($normalize($term->description), $needle)) {
                $score += 5;
            }
            if ($score > 0) {
                $ranked[$term->slug] = ['term' => $term, 'rank' => $score, 'match' => $exact ? 'exact' : 'keyword'];
            }
        }
        // A precise dictionary lookup should not be expanded by semantic suggestions.
        $exactMatches = array_filter($ranked, fn ($hit) => $hit['match'] === 'exact');
        if ($exactMatches) {
            $ranked = $exactMatches;
        }
        $mode = 'keyword';
        $warning = null;
        if (!$exactMatches && config('search.semantic_enabled') && $terms->isNotEmpty()) {
            try {
                $documents = $terms->map(fn ($term) => [
                    'id' => $term->slug,
                    'text' => implode(' ', [$term->name, $term->english, implode(' ', $term->aliases), $term->description, implode(' ', $term->keywords)]),
                ])->values()->all();
                $response = Http::connectTimeout(2)->timeout(20)->post(rtrim(config('search.semantic_url'), '/').'/search', [
                    'query' => $query, 'documents' => $documents,
                ])->throw()->json();
                if (!is_array($response['results'] ?? null)) {
                    throw new \UnexpectedValueException('Invalid semantic response');
                }
                foreach ($response['results'] as $hit) {
                    if (!is_string($hit['id'] ?? null) || !is_numeric($hit['score'] ?? null)) {
                        throw new \UnexpectedValueException('Invalid semantic result');
                    }
                    $term = $terms->firstWhere('slug', $hit['id']);
                    if (!$term || $hit['score'] < config('search.semantic_threshold')) {
                        continue;
                    }
                    $old = $ranked[$term->slug] ?? ['term' => $term, 'rank' => 0, 'match' => 'semantic'];
                    $old['rank'] += max(0, min(1, (float) $hit['score'])) * 20;
                    $ranked[$term->slug] = $old;
                }
                $mode = 'hybrid';
            } catch (\Throwable $e) {
                Log::warning('Semantic search unavailable', ['exception' => get_class($e)]);
                $warning = '意味検索を利用できないため、キーワード検索の結果を表示しています。';
            }
        }
        $results = collect($ranked)->sortByDesc('rank')->take(10)->values()->map(fn ($hit) => [
            ...$hit['term']->only(['slug', 'name', 'reading', 'english', 'category', 'description', 'status']),
            'match' => $hit['match'],
            'related_terms' => $hit['term']->relatedTerms->map(fn ($term) => $term->only(['slug', 'name']))->values()->all(),
        ])->all();
        return ['query' => $query, 'mode' => $mode, 'warning' => $warning, 'data' => $results];
    }
}
