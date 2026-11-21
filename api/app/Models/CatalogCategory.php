<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CatalogCategory extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'icon', 'sort_order', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'sort_order' => 'integer'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function fields()
    {
        return $this->hasMany(CatalogFieldDefinition::class, 'category_id')->orderBy('sort_order')->orderBy('id');
    }

    public function activeFields()
    {
        return $this->fields()->whereNull('archived_at');
    }

    public function listings()
    {
        return $this->hasMany(CatalogListing::class, 'category_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
