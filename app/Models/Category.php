<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'code', 'description'];

    protected $appends = ['style'];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /** @return array{icon: string, color: string} */
    public function style(): array
    {
        $styles = config('itrem.category_styles');

        return $styles[$this->code] ?? $styles['*'];
    }

    public function getStyleAttribute(): array
    {
        return $this->style();
    }
}
