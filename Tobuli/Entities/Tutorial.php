<?php

namespace Tobuli\Entities;

use Tobuli\Traits\Filterable;
use Tobuli\Traits\Searchable;

/**
 * A tutorial video of the mobile app: a title, an optional text and a YouTube link the admin pastes.
 */
class Tutorial extends AbstractEntity
{
    use Searchable, Filterable;

    protected $table = 'tutorials';

    protected $fillable = [
        'title',
        'description',
        'youtube_url',
        'active',
        'order',
    ];

    protected $searchable = [
        'title',
        'description',
        'youtube_url',
    ];

    protected $filterables = [
        'active',
    ];

    /**
     * The 11 character video id of a YouTube link (watch, youtu.be, shorts, embed, live), or null.
     * The mobile app reads the same kinds of links, so a link accepted here always plays there.
     */
    public static function youtubeId($url)
    {
        $url = trim((string) $url);

        if (preg_match('/^[\w-]{11}$/', $url)) {
            return $url;
        }

        if (preg_match('#^https?://(?:www\.|m\.|music\.)?youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/|v/)([\w-]{11})#i', $url, $match)) {
            return $match[1];
        }

        if (preg_match('#^https?://youtu\.be/([\w-]{11})#i', $url, $match)) {
            return $match[1];
        }

        return null;
    }
}
