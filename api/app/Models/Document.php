<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Document extends Model
{
    protected $fillable = [
        'documentable_type', 'documentable_id', 'category', 'path', 'original_name', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'documentable_id' => 'integer',
            'uploaded_by' => 'integer',
        ];
    }

    public function documentable()
    {
        return $this->morphTo();
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
