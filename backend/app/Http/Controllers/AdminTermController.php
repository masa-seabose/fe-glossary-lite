<?php

namespace App\Http\Controllers;

use App\Models\Term;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminTermController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['draft', 'published'])],
            'review_status' => ['nullable', Rule::in(['draft', 'in_review', 'approved'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        return Term::query()->withCount('relatedTerms')->when($input['q'] ?? null, fn ($q, $value) => $q->where(function ($q) use ($value) {
            $q->where('name', 'like', "%$value%")
                ->orWhere('reading', 'like', "%$value%")
                ->orWhere('english', 'like', "%$value%");
        }))->when($input['status'] ?? null, fn ($q, $value) => $q->where('status', $value))
            ->when($input['review_status'] ?? null, fn ($q, $value) => $q->where('review_status', $value))
            ->orderBy('reading')->orderBy('id')->paginate(30);
    }

    public function options()
    {
        return response()->json(['data' => Term::orderBy('reading')->get(['slug', 'name', 'category'])]);
    }

    public function show(Term $term)
    {
        return response()->json(['data' => $term->load('relatedTerms')]);
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, Term $term)
    {
        return $this->save($request, $term);
    }

    private function save(Request $request, ?Term $term)
    {
        $input = $request->validate([
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $term ? Rule::in([$term->slug]) : Rule::unique('terms', 'slug')],
            'name' => ['required', 'string', 'max:255'],
            'reading' => ['required', 'string', 'max:255'],
            'english' => ['nullable', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'aliases' => ['present', 'array', 'max:100'], 'aliases.*' => ['required', 'string', 'max:255', 'distinct'],
            'keywords' => ['present', 'array', 'max:100'], 'keywords.*' => ['required', 'string', 'max:255', 'distinct'],
            'related' => ['present', 'array', 'max:100'],
            'related.*' => ['required', 'string', 'distinct', Rule::exists('terms', 'slug'), Rule::notIn([$request->input('slug')])],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'review_status' => ['required', Rule::in(['draft', 'in_review', 'approved'])],
            'expected_updated_at' => [$term ? 'required' : 'nullable', 'date'],
            'syllabus' => ['nullable', 'array:major,middle,minor,item,group,source,editorial_status'],
            'syllabus.major' => ['nullable', 'array:number,name'],
            'syllabus.middle' => ['nullable', 'array:number,name'],
            'syllabus.minor' => ['nullable', 'array:number,name'],
            'syllabus.major.number' => ['nullable', 'integer', 'min:0', 'max:999'],
            'syllabus.middle.number' => ['nullable', 'integer', 'min:0', 'max:999'],
            'syllabus.minor.number' => ['nullable', 'integer', 'min:0', 'max:999'],
            'syllabus.major.name' => ['nullable', 'string', 'max:255'],
            'syllabus.middle.name' => ['nullable', 'string', 'max:255'],
            'syllabus.minor.name' => ['nullable', 'string', 'max:255'],
            'syllabus.item' => ['nullable', 'string', 'max:255'],
            'syllabus.group' => ['nullable', 'string', 'max:255'],
            'syllabus.source' => ['nullable', 'string', 'max:1000'],
            'syllabus.editorial_status' => ['nullable', 'string', 'max:255'],
        ]);
        if ($input['status'] === 'published' && $input['review_status'] !== 'approved') {
            throw ValidationException::withMessages(['status' => '公開するには校閲状態を「校閲済み」にしてください。']);
        }
        $saved = DB::transaction(function () use ($term, $input, $request) {
            $record = $term ? Term::lockForUpdate()->findOrFail($term->id) : new Term;
            if ($term && !Carbon::parse($input['expected_updated_at'])->equalTo($record->updated_at)) {
                abort(409, '別の操作で更新されています。一覧から読み込み直して内容を確認してください。');
            }
            $attributes = $input;
            unset($attributes['related'], $attributes['expected_updated_at']);
            $attributes['english'] = $input['english'] ?? '';
            $attributes['reviewed_at'] = $input['review_status'] === 'approved' ? now() : null;
            $attributes['reviewed_by'] = $input['review_status'] === 'approved' ? $request->user()->id : null;
            if (isset($attributes['syllabus'])) {
                $attributes['syllabus']['editorial_status'] = match ($input['review_status']) {
                    'approved' => '校閲済み', 'in_review' => '校閲中', default => '未校閲',
                };
            }
            $record->fill($attributes);
            // Second precision DB timestamps must still change on rapid successive edits.
            if ($record->exists && now()->lessThanOrEqualTo($record->updated_at)) {
                $record->updated_at = $record->updated_at->copy()->addSecond();
            } elseif ($record->exists && now()->startOfSecond()->equalTo($record->updated_at)) {
                $record->updated_at = $record->updated_at->copy()->addSecond();
            }
            $record->save();
            $record->relatedTerms()->sync(Term::whereIn('slug', $input['related'])->pluck('id'));
            return $record->fresh()->load('relatedTerms');
        });
        return response()->json(['data' => $saved], $term ? 200 : 201);
    }
}
