<?php

namespace Tobuli\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Tobuli\Traits\Searchable;

class BlogPost extends AbstractEntity
{
    use Searchable;

    const STATUS_DRAFT = 'draft';
    const STATUS_PUBLISHED = 'published';

    protected $table = 'blog_posts';

    protected $fillable = [
        'title',
        'slug',
        'excerpt',
        'content',
        'featured_image',
        'status',
        'published_at',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'canonical_url',
        'noindex',
        'author_id',
    ];

    protected $casts = [
        'noindex' => 'boolean',
        'published_at' => 'datetime',
    ];

    protected array $searchable = [
        'title',
        'slug',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PUBLISHED)
            ->where(function ($q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', Carbon::now());
            });
    }

    public function getIsLiveAttribute(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && (!$this->published_at || $this->published_at->lte(Carbon::now()));
    }

    public function getUrlAttribute(): string
    {
        return route('blog.show', $this->slug);
    }

    public function getImageUrlAttribute(): ?string
    {
        if (!$this->featured_image) {
            return null;
        }

        return preg_match('#^https?://#i', $this->featured_image)
            ? $this->featured_image
            : url($this->featured_image);
    }

    public function getSeoTitleAttribute(): string
    {
        return $this->meta_title ?: $this->title;
    }

    public function getSeoDescriptionAttribute(): string
    {
        $text = $this->meta_description ?: ($this->excerpt ?: strip_tags((string)$this->content));

        return Str::limit(trim(preg_replace('/\s+/', ' ', html_entity_decode($text))), 160, '…');
    }

    public function getReadingMinutesAttribute(): int
    {
        return max(1, (int)ceil(str_word_count(strip_tags((string)$this->content)) / 200));
    }

    public static function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'post';
        $slug = $base;
        $i = 2;

        while (static::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
