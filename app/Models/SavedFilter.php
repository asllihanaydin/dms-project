<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedFilter extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'module',
        'filters',
        'filters_json',
    ];

    protected $casts = [
        'filters' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getFiltersJsonAttribute(): array
    {
        return is_array($this->filters) ? $this->filters : [];
    }

    public function setFiltersJsonAttribute($value): void
    {
        $this->attributes['filters'] = is_string($value)
            ? $value
            : json_encode($value ?: [], JSON_UNESCAPED_UNICODE);
    }
}
