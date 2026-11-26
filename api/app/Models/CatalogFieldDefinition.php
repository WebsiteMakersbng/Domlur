<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogFieldDefinition extends Model
{
    public const TYPES = ['text', 'number', 'select', 'multiselect', 'boolean', 'date'];

    /** Where the "Post your ad" page asks for a field. */
    public const STEPS = ['type', 'intent', 'details', 'price'];

    protected $fillable = ['category_id', 'key', 'label', 'type', 'options', 'is_required', 'is_filterable', 'sort_order', 'archived_at', 'step', 'show_when', 'unit'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'show_when' => 'array',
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

    /** Whether this field applies to a listing with these attribute values (fields without a condition always do). */
    public function appliesTo(array $values): bool
    {
        $rule = $this->show_when;
        if (! is_array($rule) || ! isset($rule['key'], $rule['in'])) {
            return true;
        }
        $value = $values[$rule['key']] ?? null;

        return is_string($value) && in_array($value, (array) $rule['in'], true);
    }
}
