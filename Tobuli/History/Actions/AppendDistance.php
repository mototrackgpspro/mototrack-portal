<?php

namespace Tobuli\History\Actions;

use Illuminate\Database\QueryException;
use Tobuli\Services\DeviceDistance;
use Tobuli\Services\TrackDistance;

class AppendDistance extends ActionAppend
{
    const CHUNK = 5000;

    /** position id => km */
    protected $km = [];

    static public function required()
    {
        return [
            AppendDistanceGPS::class,
        ];
    }

    public function boot()
    {
        // MotoTrack: trip reports count km by the same rules as Playback (GPS jumps, spikes and parked drift are not
        // driving), not the straight line between every two points
        try {
            $device = $this->getDevice();
            $from = (string) $this->history->getDateFrom();

            $this->km = TrackDistance::pointKm(
                $this->rows($from, (string) $this->history->getDateTo()),
                DeviceDistance::previousPoint($device, $from)
            );
        } catch (QueryException $exception) {
            // no positions table yet
            if ($exception->getCode() != '42S02') {
                throw $exception;
            }
        }
    }

    public function proccess(&$position)
    {
        $position->distance = ($this->km[$position->id] ?? 0) * DeviceDistance::factor((int) $this->getDevice()->id);
    }

    /** the points of the period in time order, read in parts (little memory) */
    protected function rows(string $from, string $to): \Generator
    {
        $query = $this->getDevice()->positions()
            ->where('time', '>=', $from)
            ->where('time', '<=', $to)
            ->orderBy('time')
            ->orderBy('id')
            ->toBase();

        $page = 1;

        do {
            $rows = (clone $query)
                ->forPage($page++, self::CHUNK)
                ->get(['id', 'time', 'latitude', 'longitude', 'speed', 'valid', 'other']);

            foreach ($rows as $row) {
                yield $row;
            }
        } while ($rows->count() == self::CHUNK);
    }
}
