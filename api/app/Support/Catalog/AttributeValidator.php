<?php

namespace App\Support\Catalog;

use App\Models\CatalogCategory;
use App\Models\CatalogFieldDefinition;
use Illuminate\Validation\ValidationException;

/**
 * Validates and normalises a listing's `attributes` against its category's
 * ACTIVE field definitions. Unknown keys are rejected (never stored), so the
 * stored JSON can only ever contain configured, typed values.
 */
class AttributeValidator
{
    /** @return array<string, mixed> cleaned values keyed by field key */
    public static function clean(CatalogCategory $category, array $values): array
    {
        $fields = $category->activeFields()->get()->keyBy('key');
        $errors = [];
        $clean = [];

        foreach ($values as $key => $value) {
            if (! $fields->has($key)) {
                $errors["attributes.$key"] = ["Unknown attribute '$key' for this category."];
            }
        }

        /** @var CatalogFieldDefinition $field */
        foreach ($fields as $key => $field) {
            // A field that does not apply to the chosen type (e.g. BHK for a plot) is neither required nor stored.
            if (! $field->appliesTo($values)) {
                continue;
            }
            $present = array_key_exists($key, $values) && $values[$key] !== null && $values[$key] !== '';

            if (! $present) {
                if ($field->is_required) {
                    $errors["attributes.$key"] = ["{$field->label} is required."];
                }

                continue;
            }

            $value = $values[$key];
            $options = $field->options ?? [];

            switch ($field->type) {
                case 'text':
                    if (! is_string($value) || mb_strlen($value) > 200) {
                        $errors["attributes.$key"] = ["{$field->label} must be text up to 200 characters."];
                    } else {
                        $clean[$key] = trim($value);
                    }
                    break;
                case 'number':
                    if (! is_numeric($value)) {
                        $errors["attributes.$key"] = ["{$field->label} must be a number."];
                    } else {
                        $clean[$key] = $value + 0;
                    }
                    break;
                case 'boolean':
                    if (! is_bool($value)) {
                        $errors["attributes.$key"] = ["{$field->label} must be true or false."];
                    } else {
                        $clean[$key] = $value;
                    }
                    break;
                case 'select':
                    if (! is_string($value) || ! in_array($value, $options, true)) {
                        $errors["attributes.$key"] = ["{$field->label} must be one of the allowed options."];
                    } else {
                        $clean[$key] = $value;
                    }
                    break;
                case 'date':
                    $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
                    if (! $date || $date->format('Y-m-d') !== $value) {
                        $errors["attributes.$key"] = ["{$field->label} must be a date (YYYY-MM-DD)."];
                    } else {
                        $clean[$key] = $value;
                    }
                    break;
                case 'multiselect':
                    if (! is_array($value) || array_diff($value, $options) !== []) {
                        $errors["attributes.$key"] = ["{$field->label} must only contain allowed options."];
                    } else {
                        $clean[$key] = array_values(array_unique($value));
                    }
                    break;
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }
}
