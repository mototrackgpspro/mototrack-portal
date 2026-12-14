<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tobuli\Services\PermissionService;

class LocalAdminUserSeeder extends Seeder
{
    public function run()
    {
        if (! app()->environment('local')) {
            $this->command?->error('LocalAdminUserSeeder can only run when APP_ENV=local.');
            return;
        }

        $dbHost = (string) config('database.connections.mysql.host', '');
        $localHosts = ['127.0.0.1', 'localhost', '::1', 'mysql', 'db'];

        if (! in_array(strtolower($dbHost), $localHosts, true)) {
            $this->command?->error("Refusing to seed: DB_HOST ({$dbHost}) is not a local database.");
            return;
        }

        $email = env('LOCAL_ADMIN_EMAIL', 'admin@localhost.test');
        $password = env('LOCAL_ADMIN_PASSWORD', 'Admin1234!');
        $now = date('Y-m-d H:i:s');

        $existing = DB::table('users')->where('email', $email)->first();
        $columns = array_flip(Schema::getColumnListing('users'));

        $attributes = array_intersect_key([
            'active'            => 1,
            'group_id'          => PermissionService::GROUP_ADMIN,
            'password'          => Hash::make($password),
            'map_id'            => config('tobuli.main_settings.default_map'),
            'available_maps'    => serialize(config('tobuli.main_settings.available_maps')),
            'email_verified_at' => $now,
            'deleted_at'        => null,
            'updated_at'        => $now,
        ], $columns);

        if ($existing) {
            DB::table('users')->where('id', $existing->id)->update($attributes);
            $userId = $existing->id;
        } else {
            $insert = array_intersect_key(array_merge($attributes, [
                'email'      => $email,
                'created_at' => $now,
            ]), $columns);
            $userId = DB::table('users')->insertGetId($insert);
        }

        $permissions = (new PermissionService())->getByGroupId(PermissionService::GROUP_ADMIN);
        $rows = [];

        foreach ($permissions as $name => $modes) {
            $rows[] = array_merge([
                'user_id' => $userId,
                'name'    => $name,
            ], $modes);
        }

        DB::table('user_permissions')->where('user_id', $userId)->delete();
        DB::table('user_permissions')->insert($rows);

        $this->command?->info("Local admin ready: {$email} / {$password} (user_id={$userId})");
    }
}
