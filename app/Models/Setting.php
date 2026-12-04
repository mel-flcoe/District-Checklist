<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $table = 'dc_setting';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        try {
            return Cache::remember("dc_setting:{$key}", 60, function () use ($key, $default) {
                $row = static::query()->where('key', $key)->first();

                return $row?->value ?? $default;
            });
        } catch (\Throwable) {
            // Migrations not applied yet (e.g. fresh PHPUnit) — use config default.
            return $default;
        }
    }

    public static function setValue(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );

        Cache::forget("dc_setting:{$key}");
    }
}
