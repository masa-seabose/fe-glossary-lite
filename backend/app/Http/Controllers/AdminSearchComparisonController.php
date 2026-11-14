<?php

namespace App\Http\Controllers;

use App\Services\TermSearch;
use Illuminate\Http\Request;

class AdminSearchComparisonController extends Controller
{
    public function __invoke(Request $request, TermSearch $search)
    {
        $input = $request->validate(['query' => ['required', 'string', 'max:500'], 'category' => ['nullable', 'string', 'max:255']]);
        // Private evaluation only: public search never gets this draft override.
        return response()->json([
            'baseline' => $search->search($input['query'], $input['category'] ?? null, 'baseline', true),
            'triple' => $search->search($input['query'], $input['category'] ?? null, 'triple', true),
            'scope' => '管理画面の比較では非公開の原稿も対象にしています。',
        ]);
    }
}
