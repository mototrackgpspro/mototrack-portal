<?php

namespace Tobuli\Entities;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tobuli\Traits\Filterable;
use Tobuli\Traits\Searchable;

class SubRegion extends AbstractEntity
{
    use Searchable, Filterable;

    protected $table = 'sub_regions';

    protected $fillable = [
        'region_id',
        'title',
    ];

    protected $searchable = [
        'title',
        'region.title',
    ];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
