<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Term extends Model
{
    protected $fillable = ['slug', 'name', 'reading', 'english', 'aliases', 'category', 'description', 'keywords', 'status', 'syllabus', 'review_status', 'reviewed_at', 'reviewed_by'];

    protected function casts(): array
    {
        return ['aliases' => 'array', 'keywords' => 'array', 'syllabus' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function relatedTerms(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'term_relations', 'term_id', 'related_term_id');
    }
}
