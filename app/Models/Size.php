<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Size extends Model
{
    use HasFactory;

    /**
     * Get the medicines associated with this size.
     */
    public function medicines(): BelongsToMany
    {
        return $this->belongsToMany(Medicine::class, 'medicine_stocks')
            ->withPivot(['quantity', 'quantity_reduction'])
            ->withTimestamps();
    }

    /**
     * Get the medicine stock variations associated with this size.
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(MedicineStock::class);
    }
}
