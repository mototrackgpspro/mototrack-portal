<?php

namespace Tobuli\Services;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tobuli\Entities\User;

/**
 * MotoTrack: the sub regions of a staff member (Staff -> Add / Edit staff, several can be picked).
 * users.sub_region_id keeps the first one, so code that reads one sub region still works.
 * The table is created automatically the first time it is needed (no migration step).
 */
class StaffSubRegions
{
    const TABLE = 'user_sub_regions';

    public static function ensureTable(): void
    {
        static $done = false;
        if ($done) return;

        if (!Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $t) {
                $t->unsignedInteger('user_id');
                $t->unsignedInteger('sub_region_id');
                $t->primary(['user_id', 'sub_region_id']);
            });
        }

        $done = true;
    }

    /** @return int[] the user's sub region ids; falls back to users.sub_region_id for staff saved before */
    public static function ids(User $user): array
    {
        self::ensureTable();

        $ids = DB::table(self::TABLE)->where('user_id', $user->id)->pluck('sub_region_id')->map('intval')->all();

        return $ids ?: ($user->sub_region_id ? [(int) $user->sub_region_id] : []);
    }

    public static function sync(User $user, array $ids): void
    {
        self::ensureTable();

        DB::table(self::TABLE)->where('user_id', $user->id)->delete();

        if ($ids) {
            DB::table(self::TABLE)->insert(array_map(function ($id) use ($user) {
                return ['user_id' => $user->id, 'sub_region_id' => $id];
            }, $ids));
        }
    }
}
