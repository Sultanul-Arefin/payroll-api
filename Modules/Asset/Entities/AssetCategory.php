<?php

namespace Modules\Asset\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssetCategory extends Model
{
    protected $fillable = ['company_id', 'name'];

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class, 'category_id', 'id');
    }
}
