<?php

namespace App\Http\Controllers;

use App\Services\SearchSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminSearchSettingsController extends Controller
{
    public function show(SearchSettings $settings)
    {
        return response()->json(['data' => $settings->details()]);
    }

    public function update(Request $request, SearchSettings $settings)
    {
        $input = $request->validate(['strategy' => ['required', Rule::in(['baseline', 'triple'])]]);
        return response()->json(['data' => $settings->save($input['strategy'], $request->user()->id)]);
    }
}
