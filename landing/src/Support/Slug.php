<?php

namespace Landing\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class Slug
{
    /** Slug unik pada tabel model (abaikan baris model itu sendiri). */
    public static function unique(Model $model, string $source, string $column = 'slug'): string
    {
        $base = Str::slug($source) ?: 'item';
        $base = Str::limit($base, 150, '');
        $slug = $base;
        $i = 2;

        $query = fn (string $candidate) => $model->newQuery()
            ->when(method_exists($model, 'bootSoftDeletes'), fn ($q) => $q->withTrashed())
            ->where($column, $candidate)
            ->when($model->exists, fn ($q) => $q->whereKeyNot($model->getKey()))
            ->exists();

        while ($query($slug)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
