<?php

namespace Tobuli\Entities;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Tobuli\Traits\Searchable;

class Region extends AbstractEntity
{
    use Searchable;

    protected $table = 'regions';

    protected $fillable = [
        'title',
    ];

    protected $searchable = [
        'title',
    ];

    public function subRegions(): HasMany
    {
        return $this->hasMany(SubRegion::class);
    }
}
