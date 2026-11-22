<?php

namespace App\Http\Controllers\Api\V1\Admin\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\CatalogCategory;
use App\Models\CatalogFieldDefinition;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Runtime category + attribute management — the reason a ninth category (or a
 * new attribute) needs no deploy. Super-admin only for now; the finer-grained
 * permission model arrives in slice 2. Slugs are immutable once created so
 * public URLs and homepage links stay stable. Archiving never deletes data.
 */
class CategoryController extends Controller
{
    public function __construct(private AuditLogger $audit)
    {
    }

    public function index(Request $request)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        $categories = CatalogCategory::query()
            ->withCount(['listings as eligible_count' => fn ($q) => $q->eligible()])
            ->withCount('listings as total_count')
            ->with('fields')
            ->orderBy('sort_order')->orderBy('name')->get();

        return ApiResponse::ok($categories->map(fn ($c) => $this->present($c))->values());
    }

    public function store(Request $request)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:catalog_categories,slug'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $slug = $data['slug'] ?? Str::slug($data['name']);
        if ($slug === '' || CatalogCategory::where('slug', $slug)->exists()) {
            return ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
                'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.', 'fields' => ['slug' => ['That slug is empty or already used — provide a unique one.']]],
            ]);
        }

        $category = CatalogCategory::create([
            'slug' => $slug,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
            'sort_order' => $data['sort_order'] ?? ((int) CatalogCategory::max('sort_order') + 10),
        ]);

        $this->audit->log('marketplace.category_created', $request->user(), $category, ['slug' => $slug]);

        return ApiResponse::ok($this->present($category->loadCount(['listings as total_count'])), message: 'Category added.', status: 201);
    }

    /** Slug is intentionally not editable. */
    public function update(Request $request, CatalogCategory $category)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $category->update($data);
        $this->audit->log('marketplace.category_updated', $request->user(), $category, ['fields' => array_keys($data)]);

        return ApiResponse::ok($this->present($category->fresh()->loadCount(['listings as total_count'])));
    }

    public function archive(Request $request, CatalogCategory $category)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        if (! $category->isArchived()) {
            // Counted BEFORE archiving: eligibility depends on the category being active.
            $hidden = $category->listings()->eligible()->count();
            $category->update(['archived_at' => now()]);
            $this->audit->log('marketplace.category_archived', $request->user(), $category, ['listings_hidden' => $hidden]);
        }

        return ApiResponse::ok($this->present($category->fresh()->loadCount(['listings as total_count'])));
    }

    public function restore(Request $request, CatalogCategory $category)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        if ($category->isArchived()) {
            $category->update(['archived_at' => null]);
            $this->audit->log('marketplace.category_restored', $request->user(), $category);
        }

        return ApiResponse::ok($this->present($category->fresh()->loadCount(['listings as total_count'])));
    }

    public function storeField(Request $request, CatalogCategory $category)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        $data = $request->validate([
            'key' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('catalog_field_definitions', 'key')->where('category_id', $category->id)],
            'label' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(CatalogFieldDefinition::TYPES)],
            'options' => ['nullable', 'array', 'max:50'],
            'options.*' => ['string', 'max:80'],
            'is_required' => ['nullable', 'boolean'],
            'is_filterable' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        if (in_array($data['type'], ['select', 'multiselect'], true) && empty($data['options'])) {
            return ApiResponse::error('validation_error', 'Please check the fields you submitted.', 422, [
                'error' => ['code' => 'validation_error', 'message' => 'Please check the fields you submitted.', 'fields' => ['options' => ['Select fields need at least one option.']]],
            ]);
        }

        $field = $category->fields()->create([
            'key' => $data['key'],
            'label' => $data['label'],
            'type' => $data['type'],
            'options' => in_array($data['type'], ['select', 'multiselect'], true) ? array_values($data['options']) : null,
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_filterable' => (bool) ($data['is_filterable'] ?? false),
            'sort_order' => $data['sort_order'] ?? ((int) $category->fields()->max('sort_order') + 10),
        ]);

        $this->audit->log('marketplace.field_created', $request->user(), $field, ['category' => $category->slug, 'key' => $field->key]);

        return ApiResponse::ok($this->presentField($field), message: 'Attribute added.', status: 201);
    }

    /** Key and type are immutable; label, options and flags can change. */
    public function updateField(Request $request, CatalogFieldDefinition $field)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:120'],
            'options' => ['nullable', 'array', 'max:50'],
            'options.*' => ['string', 'max:80'],
            'is_required' => ['nullable', 'boolean'],
            'is_filterable' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $field->update($data);
        $this->audit->log('marketplace.field_updated', $request->user(), $field, ['fields' => array_keys($data)]);

        return ApiResponse::ok($this->presentField($field->fresh()));
    }

    public function archiveField(Request $request, CatalogFieldDefinition $field)
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        if ($field->archived_at === null) {
            $field->update(['archived_at' => now()]);
            $this->audit->log('marketplace.field_archived', $request->user(), $field);
        }

        return ApiResponse::ok($this->presentField($field->fresh()));
    }

    private function deny(Request $request)
    {
        return $request->user()?->hasPermission('marketplace.categories.manage')
            ? null
            : ApiResponse::error('forbidden', 'Only a super admin can manage marketplace categories.', 403);
    }

    private function present(CatalogCategory $c): array
    {
        return [
            'id' => $c->id,
            'slug' => $c->slug,
            'name' => $c->name,
            'description' => $c->description,
            'icon' => $c->icon,
            'sort_order' => $c->sort_order,
            'archived_at' => $c->archived_at?->toIso8601String(),
            'eligible_count' => isset($c->eligible_count) ? (int) $c->eligible_count : null,
            'total_count' => isset($c->total_count) ? (int) $c->total_count : null,
            'fields' => $c->relationLoaded('fields') ? $c->fields->map(fn ($f) => $this->presentField($f))->values() : null,
        ];
    }

    private function presentField(CatalogFieldDefinition $f): array
    {
        return [
            'id' => $f->id,
            'key' => $f->key,
            'label' => $f->label,
            'type' => $f->type,
            'options' => $f->options,
            'is_required' => $f->is_required,
            'is_filterable' => $f->is_filterable,
            'sort_order' => $f->sort_order,
            'archived_at' => $f->archived_at?->toIso8601String(),
        ];
    }
}
