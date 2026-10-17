<?php

namespace Tobuli\Helpers\GeoLocation;

use Language;
use Illuminate\Support\Facades\Cache;

class GeoCache
{
    /**
     * @var Cache
     */
    protected $drive;

    /**
     * @var int
     */
    protected $expiration;

    public function __construct()
    {
        $this->expiration = (int)settings('main_settings.geocoder_cache_days') * 24 * 60 * 60;
        $this->language = Language::iso();

        $this->drive();
    }

    private function drive()
    {
        $this->drive = null;

        try {
            if ($drive = config('tobuli.geocoder_cache_driver')) {
                $this->drive = Cache::store($drive);
            }
        } catch (\Exception $e) {
            $this->drive = null;
        }
    }

    private function key($method, $parameters)
    {
        if (!is_array($parameters)) {
            $parameters = [$parameters];
        }

        $parameters[] = $method;
        $parameters[] = $this->language;

        return implode(',', $parameters);
    }

    /**
     * Read a cached answer without calling the geocoder. Returns null when it is not cached.
     */
    public function peek($method, $parameters)
    {
        if (!$this->drive) {
            return null;
        }

        return $this->drive->get($this->key($method, $parameters));
    }

    public function get($method, $parameters, $callback)
    {
        return $this->drive->remember(
            $this->key($method, $parameters),
            $this->expiration,
            $callback
        );
    }

    public function flush()
    {
        $this->drive->flush();
    }
}