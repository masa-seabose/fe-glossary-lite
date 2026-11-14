<?php

namespace App\Http\Controllers;

use App\Models\Term;
use App\Services\TermSearch;
use Illuminate\Http\Request;

class TermController extends Controller
{
    public function categories()
    {
        return response()->json(['data' => Term::query()
            ->when(!config('search.include_drafts'), fn ($q) => $q->where('status', 'published'))
            ->distinct()->orderBy('category')->pluck('category')]);
    }

    public function index()
    {
        return response()->json(['data' => Term::query()
            ->when(!config('search.include_drafts'), fn ($q) => $q->where('status', 'published'))
            ->orderBy('reading')->get()]);
    }

    public function show(Term $term)
    {
        abort_if($term->status !== 'published' && !config('search.include_drafts'), 404);
        $term->load(['relatedTerms' => fn ($q) => $q->when(!config('search.include_drafts'), fn ($q) => $q->where('status', 'published'))]);
        return response()->json(['data' => $term]);
    }

    public function search(Request $request, TermSearch $search)
    {
        $input = $request->validate(['query' => ['required', 'string', 'max:500'], 'category' => ['nullable', 'string', 'max:255']]);
        return response()->json($search->search($input['query'], $input['category'] ?? null));
    }
}
