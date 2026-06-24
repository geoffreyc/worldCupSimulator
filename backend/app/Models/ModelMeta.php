<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModelMeta extends Model
{
    protected $table = 'model_meta';

    protected $fillable = ['key', 'value', 'computed_at'];

    protected $casts = [
        'value' => 'array',
        'computed_at' => 'datetime',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::where('key', $key)->value('value') ?? $default;
    }
}
