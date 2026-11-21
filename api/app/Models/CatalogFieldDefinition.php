<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogFieldDefinition extends Model
{
    public const TYPES = ['text', 'number', 'select', 'multiselect', 'boolean'];

    protected $fillable = ['category_id', 'key', 'label', 'type', 'options', 'is_required', 'is_filterable', 'sort_order', 'archived_at'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'is_filterable' => 'boolean',
            'sort_order' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function category()
    {
        return $this->belongsTo(CatalogCategory::class, 'category_id');
    }
}
