<?php

namespace App\Services;

use App\Models\Term;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TermSearch
{
    public function search(string $query, ?string $category = null, ?string $strategy = null, bool $includeDrafts = false): array
    {
        $includeDrafts = $includeDrafts || config('search.include_drafts');
        $settings = app(SearchSettings::class);
        $strategy = $strategy ?? $settings->strategy();
        $timeout = $settings->timeout();
        $corpusTerms = Term::query()->with(['relatedTerms' => fn ($q) => $q->when(!$includeDrafts, fn ($q) => $q->where('status', 'published'))->orderBy('reading')])
            ->when(!$includeDrafts, fn ($q) => $q->where('status', 'published'))->get();
        $terms = $corpusTerms->when($category, fn ($items) => $items->where('category', $category))->values();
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
        $exactMatches = array_filter($ranked, fn ($hit) => $hit['match'] === 'exact');
        if ($exactMatches) {
            $ranked = $exactMatches;
        }
        $mode = 'keyword';
        $warning = null;
        $engines = [];
        $tripleComplete = false;
        $documents = $corpusTerms->map(fn ($term) => [
            'id' => $term->slug,
            'text' => implode(' ', [$term->name, $term->english, implode(' ', $term->aliases), $term->description, implode(' ', $term->keywords)]),
        ])->values()->all();
        $baseUrl = rtrim(config('search.semantic_url'), '/');
        if (!$exactMatches && $strategy === 'triple' && config('search.semantic_enabled') && $terms->isNotEmpty()) {
            try {
                $response = Http::connectTimeout(2)->timeout($timeout)->post($baseUrl.'/search/triple', ['query' => $query, 'documents' => $documents, 'allowed_ids' => $terms->pluck('slug')->values()->all()])->throw()->json();
                if (!is_array($response['results'] ?? null) || !is_array($response['engines'] ?? null)) {
                    throw new \UnexpectedValueException('Invalid triple search response');
                }
                $tripleRanked = [];
                foreach ($response['results'] as $hit) {
                    if (!is_string($hit['id'] ?? null) || !is_numeric($hit['score'] ?? null) || !is_finite((float) $hit['score'])) {
                        throw new \UnexpectedValueException('Invalid triple result');
                    }
                    $term = $terms->firstWhere('slug', $hit['id']);
                    if ($term) {
                        $tripleRanked[$term->slug] = ['term' => $term, 'rank' => (float) $hit['score'], 'match' => 'semantic',
                            'sources' => $hit['sources'] ?? [], 'source_scores' => $hit['source_scores'] ?? [], 'selection_reasons' => $hit['selection_reasons'] ?? []];
                    }
                }
                $ranked = $tripleRanked;
                $engines = $response['engines'];
                $mode = ($response['degraded'] ?? true) ? 'partial-hybrid' : 'triple';
                $warning = ($response['degraded'] ?? true) ? '一部の検索方式を利用できないため、利用可能な検索結果を表示しています。' : null;
                $tripleComplete = true;
            } catch (\Throwable $e) {
                Log::warning('Triple search unavailable', ['exception' => get_class($e)]);
                $warning = '試験中の検索方式を利用できないため、従来の検索方式で表示しています。';
            }
        }
        if (!$exactMatches && !$tripleComplete && config('search.semantic_enabled') && $terms->isNotEmpty()) {
            try {
                $response = Http::connectTimeout(2)->timeout($strategy === 'triple' ? 5 : $timeout)->post($baseUrl.'/search', ['query' => $query, 'documents' => $documents, 'allowed_ids' => $terms->pluck('slug')->values()->all()])->throw()->json();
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
        $results = collect($ranked)->sortByDesc('rank')->when(!$tripleComplete, fn ($hits) => $hits->take(10))->values()->map(fn ($hit) => [
            ...$hit['term']->only(['slug', 'name', 'reading', 'english', 'category', 'description', 'status', 'aliases', 'abbreviation_readings']),
            'match' => $hit['match'],
            'sources' => $hit['sources'] ?? [$hit['match']],
            'source_scores' => $hit['source_scores'] ?? [],
            'selection_reasons' => $hit['selection_reasons'] ?? [],
            'related_terms' => $hit['term']->relatedTerms->map(fn ($term) => $term->only(['slug', 'name']))->values()->all(),
        ])->all();
        return ['query' => $query, 'mode' => $mode, 'warning' => $warning, 'engines' => $engines, 'data' => $results];
    }
}
