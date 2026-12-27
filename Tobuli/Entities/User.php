<?php

namespace Tobuli\Entities;

use App\Events\UserPasswordChanged;
use App\Jobs\SendEmailJob;
use App\Notifications\ResetPassword;
use Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config as LaravelConfig;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Bugsnag\BugsnagLaravel\Facades\Bugsnag as Bugsnag;
use Tobuli\Helpers\Settings\Settingable;
use Tobuli\Services\NotificationService;
use Tobuli\Traits\ChangeLogs;
use Tobuli\Traits\Chattable;
use Tobuli\Traits\Customizable;
use Tobuli\Traits\DisplayTrait;
use Tobuli\Traits\EventLoggable;
use Tobuli\Traits\FcmTokensTrait;
use Tobuli\Traits\Filterable;
use Tobuli\Traits\Searchable;
use Tobuli\Traits\SentCommandActor;

class User extends AbstractEntity implements
    AuthenticatableContract,
    CanResetPasswordContract,
    FcmTokenableInterface,
    ChattableInterface,
    DisplayInterface,
    SecondaryCredentialsInterface
{
    const VERIFY_EMAIL_TIMEOUT_MIN = 5;

    use Authenticatable, CanResetPassword, Settingable, Notifiable, Chattable,
        EventLoggable, SentCommandActor, Searchable, Filterable, Customizable,
        FcmTokensTrait, HasFactory, ChangeLogs, DisplayTrait, SoftDeletes;

    public static string $displayField = 'email';

    private $searchable = [
        'email',
        'username',
        'phone_number',
        'alt_phone_number',
        'client.first_name',
        'client.last_name',
    ];
    private $filterables = [
        'email',
    ];

	/**
	 * The database table used by the model.
	 *
	 * @var string
	 */
	protected $table = 'users';

	/**
	 * The attributes excluded from the model's JSON form.
	 *
	 * @var array
	 */
	protected $hidden = ['remember_token', 'api_hash', 'password', 'login_token', 'untouchable'];

    protected $fillable = array(
        'id',
        'active',
        'password',
        'group_id',
        'manager_id',
        'billing_plan_id',
        'map_id',
        'email',
        'devices_limit',
        'subscription_expiration',
        'lang',
        'unit_of_distance',
        'unit_of_capacity',
        'unit_of_altitude',
        'duration_format',
        'timezone_id',
        'sms_gateway',
        'sms_gateway_url',
        'api_hash',
        'api_hash_expire',
        'available_maps',
        'sms_gateway_params',
        'api_hash',
        'sms_gateway_app_date',
        'ungrouped_open',
        'week_start_day',
        'top_toolbar_open',
        'map_controls',
        'phone_number',
        'alt_phone_number',
        'client_id',
        'company_id',
        'login_periods',
        'only_one_session',
        'region_id',
        'sub_region_id',
        'device_token',
        'user_type',
        'username'
    );

    protected $casts = [
        'id' => 'integer',
        'active' => 'integer',
        'group_id' => 'integer',
        'manager_id' => 'integer',
        'billing_plan_id' => 'integer',
        'map_id' => 'integer',
        'devices_limit' => 'integer',
        'timezone_id' => 'integer',
        'region_id' => 'integer',
        'sub_region_id' => 'integer',
        'login_periods' => 'array',
        'ungrouped_open' => 'array',
        'map_controls' => 'array',
    ];

    protected $appends = ['role_id'];

    private $permissions = NULL;

    private ?UserSecondaryCredentials $loginSecondaryCredentials = null;

    protected static function boot()
    {
        parent::boot();

        if ( Auth::check() && ! Auth::user()->isGod()) {
            static::addGlobalScope(new \Tobuli\Scopes\GodUserScope());
        }

        static::saving(function ($user) {
            // MotoTrack: all times are STORED in Bangladesh time (server, PHP, MySQL and Traccar all run on
            // Asia/Dhaka), so every account uses "UTC 00:00" = show the stored time as it is, no conversion.
            // A +6:00 account would add Bangladesh time twice. Applied to new and edited accounts.
            if ($bdTimezoneId = self::bdTimezoneId()) {
                $user->timezone_id = $bdTimezoneId;
            }

            if ($user->isDirty('password')) {
                while(self::where([
                    'api_hash' => $hash = Hash::make("{$user->email}:{$user->password}")
                ])->first());
                $user->api_hash = $hash;
                $user->remember_token = null;
            }
        });

        static::creating(function (User $user) {
            if (!settings('main_settings.email_verification')) {
                $user->email_verified_at = date('Y-m-d H:i:s');
            }
        });

        static::created(function (User $user) {
            if (settings('main_settings.email_verification') && !$user->hasVerifiedEmail()) {
                $user->sendEmailVerificationNotification();
            }
        });

        static::updating(function (User $user) {
            if ($user->isDirty('group_id')) {
                $groups = [3,5];
                if (in_array($user->getOriginal('group_id'), $groups) && !in_array($user->group_id, $groups)) {
                    User::where('manager_id', $user->id)->update(['manager_id' => null]);
                }
            }
        });
    }

    public function getPasswordHashAttribute()
    {
        return md5($this->loginSecondaryCredentials->password ?? $this->password);
    }

    public function getRoleIdAttribute()
    {
        return $this->group_id;
    }

    public function setRoleIdAttribute($value)
    {
        $this->attributes['group_id'] = $value;
    }

    public function setPasswordAttribute($value)
    {
        if (empty($value)) {
            return;
        }

        $this->attributes['password'] = Hash::make($value);

        event(new UserPasswordChanged($this));
    }

    public function setAvailableMapsAttribute($value)
    {
        $this->attributes['available_maps'] = serialize(array_values($value));
    }

    public function setSmsGatewayParamsAttribute($value)
    {
        $this->attributes['sms_gateway_params'] = serialize($value);
    }

    public function setCompanyIdAttribute($value)
    {
        if (empty($value))
            $value = null;

        $this->attributes['company_id'] = $value;
    }

    public function setManagerIdAttribute($value)
    {
        if (empty($value))
            $value = null;

        $this->attributes['manager_id'] = $value;
    }

    public function setBillingPlanIdAttribute($value)
    {
        if (empty($value))
            $value = null;

        $this->attributes['billing_plan_id'] = $value;
    }

    public function setExpirationDateAttribute($value)
    {
        $this->attributes['subscription_expiration'] = $value;
    }

    /**
     * MotoTrack: the account's expiration date is also the expiry date of the account's devices.
     * Called after an admin sets / changes the date in the user form (also for a new account).
     * Not for admins (they see every device). Written with a plain query, so the device "saved" hook
     * (which copies device dates back to the account) is not triggered again.
     */
    public function applyExpirationToDevices(): int
    {
        if ((int) $this->group_id === 1) {
            return 0;
        }

        $date = $this->subscription_expiration;

        if (empty($date) || strpos((string) $date, '0000-00-00') === 0) {
            return 0;
        }

        $deviceIds = DB::table('user_device_pivot')->where('user_id', $this->id)->pluck('device_id')->all();

        if (! $deviceIds) {
            return 0;
        }

        return DB::table('devices')->whereIn('id', $deviceIds)->update(['expiration_date' => $date]);
    }

    /**
     * MotoTrack: when a device's expiry date changes (plan bought on the web or in the app, admin edit),
     * the expiration date of its customer accounts follows: it becomes the latest expiry date of that
     * account's devices. Accounts without an expiration date (unlimited) and admins are not changed.
     */
    public static function syncExpirationFromDevice($deviceId): void
    {
        $userIds = DB::table('user_device_pivot')->where('device_id', $deviceId)->pluck('user_id')->all();

        if (! $userIds) {
            return;
        }

        $users = DB::table('users')
            ->whereIn('id', $userIds)
            ->where('group_id', '!=', 1)
            ->whereNotNull('subscription_expiration')
            ->where('subscription_expiration', '!=', '0000-00-00 00:00:00')
            ->get(['id', 'subscription_expiration']);

        foreach ($users as $user) {
            $latest = DB::table('devices')
                ->join('user_device_pivot', 'user_device_pivot.device_id', '=', 'devices.id')
                ->where('user_device_pivot.user_id', $user->id)
                ->whereNotNull('devices.expiration_date')
                ->where('devices.expiration_date', '>', '1971-01-01 00:00:00')
                ->max('devices.expiration_date');

            if ($latest && $latest != $user->subscription_expiration) {
                DB::table('users')->where('id', $user->id)->update(['subscription_expiration' => $latest]);
            }
        }
    }

    /**
     * MotoTrack: corporate customers are billed by hand. Their account and vehicles never expire, whatever the
     * expiry date says. Only customer accounts (group 2) count: a staff account attached to many vehicles must
     * not stop all of them from expiring.
     */
    public function isCorporateCustomer(): bool
    {
        return (int) $this->group_id === 2 && $this->user_type === 'corporate';
    }

    /**
     * MotoTrack: customer sub-account created by a main customer account.
     * Distinguished from normal customers under a reseller/manager (group 3/5) by checking that manager is also group 2.
     */
    public function isSubAccount(): bool
    {
        if ((int) $this->group_id !== 2 || empty($this->manager_id)) {
            return false;
        }

        static $managerGroups = [];
        $mid = (int) $this->manager_id;

        if (!array_key_exists($mid, $managerGroups)) {
            $managerGroups[$mid] = (int) DB::table('users')->where('id', $mid)->value('group_id');
        }

        return $managerGroups[$mid] === 2;
    }

    /**
     * MotoTrack: main customer account (group 2, not a sub-account) can create and manage sub-accounts from the portal.
     */
    public function canManageSubAccounts(): bool
    {
        return (int) $this->group_id === 2 && ! $this->isSubAccount();
    }

    /** MotoTrack: customer sub-accounts belonging to this main customer account. */
    public function customerSubAccounts()
    {
        return $this->hasMany(self::class, 'manager_id', 'id')->where('group_id', 2);
    }

    /** MotoTrack: subquery (device_id) of the vehicles of corporate customers. */
    public static function corporateDeviceIdsQuery($query): void
    {
        $query->select('user_device_pivot.device_id')
            ->from('user_device_pivot')
            ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
            ->where('users.group_id', 2)
            ->where('users.user_type', 'corporate')
            ->whereNull('users.deleted_at');
    }

    /**
     * MotoTrack: [device_id => index] of the vehicles of corporate customers. One query, kept for 60 seconds:
     * isExpired() runs for thousands of vehicles, and long-running workers must still see a changed user type.
     */
    public static function corporateDeviceIds(): array
    {
        static $ids = null, $loadedAt = 0;

        if ($ids === null || time() - $loadedAt >= 60) {
            $query = DB::query();
            self::corporateDeviceIdsQuery($query);
            $ids = array_flip($query->pluck('device_id')->all());
            $loadedAt = time();
        }

        return $ids;
    }

    /** MotoTrack: leaves corporate customers out of the "expiring" / "expired" account lists. */
    private function excludeCorporateCustomers($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('users.user_type')
                ->orWhere('users.user_type', '!=', 'corporate')
                ->orWhere('users.group_id', '!=', 2);
        });
    }

    /** MotoTrack: id of the "UTC 00:00" timezone row (no conversion - times are stored in Bangladesh time). */
    public static function bdTimezoneId(): ?int
    {
        static $id = false;

        if ($id === false) {
            try {
                $id = Timezone::where('zone', '+0hours')->value('id');
                $id = $id ? (int) $id : null;
            } catch (\Throwable $e) {
                $id = null;
            }
        }

        return $id;
    }

    //to keep existing functionality
    public function getUserTimezoneAttribute()
    {
        return Cache::store('array')
            ->rememberForever("users.{$this->id}.timezone", function () {
                if (! $this->relationLoaded('timezone')) {
                    $this->load('timezone');
                }

                return $this->getRelation('timezone') ?: new Timezone();
            });
    }

    public function getAvailableMapsAttribute($value)
    {
        try {
            $list = unserialize($value);
            $maps = array_keys(getAvailableMaps());

            $list = array_filter($list, function($id) use ($maps) {
                return in_array($id, $maps);
            });

            return array_values($list);
        } catch (\Exception $e) {
            return [];
        }
    }

    public function getSmsGatewayParamsAttribute($value)
    {
        return unserialize($value);
    }

    public function getUnitOfSpeedAttribute() {
        return trans("front.dis_h_{$this->unit_of_distance}");
    }

    public function getDistanceUnitHourAttribute() {
        return $this->unit_of_speed;
    }

    public function getWeekStartWeekdayAttribute($value)
    {
        $weekdays = [
            'sunday',
            'monday',
            'tuesday',
            'wednesday',
            'thursday',
            'friday',
            'saturday',
        ];

        return Arr::get($weekdays, $this->week_start_day, 'monday');
    }

    public function getPlanIdAttribute()
    {
        return $this->billing_plan_id;
    }

    public function getExpirationDateAttribute()
    {
        return $this->subscription_expiration;
    }

    public function timezone() {
        return $this->hasOne('Tobuli\Entities\Timezone', 'id', 'timezone_id');
    }

    public function manager() {
        return $this->hasOne('Tobuli\Entities\User', 'id', 'manager_id');
    }

    public function billing_plan() {
        return $this->hasOne('Tobuli\Entities\BillingPlan', 'id', 'billing_plan_id');
    }

    public function alerts() {
        return $this->hasMany('Tobuli\Entities\Alert', 'user_id', 'id');
    }

    public function secondaryCredentials(): HasMany
    {
        return $this->hasMany(UserSecondaryCredentials::class);
    }

    public function accessibleDevices() {
        // MotoTrack: the app's reports for Sales cover the same vehicles as his vehicle list
        if (config('tobuli.api') && \Staff\Roles::isSales($this)) {
            return $this->apiDevices();
        }

        // Regional Head (staff module): on the read-only distance report pages only,
        // "my devices" = the vehicles of the customers in his region. Everywhere else unchanged.
        if (in_array((int) $this->group_id, [7], true)
            && app()->providerIsLoaded(\Staff\StaffServiceProvider::class)
            && \Illuminate\Support\Str::is('reports.distance_report_*', (string) optional(request()->route())->getName())
        ) {
            $regionDeviceIds = (new \Staff\Scope($this))->deviceIds();

            return $this->hasMany('Tobuli\Entities\Device', 'user_id', 'id')
                ->orWhere(function ($query) use ($regionDeviceIds) {
                    $query->whereIn('devices.id', $regionDeviceIds ?: [0]);
                })
                ->orderBy('devices.name', 'asc');
        }

        if ($this->isAdmin() || $this->isGlobalManager()) {
            $relation = $this->hasMany('Tobuli\Entities\Device', 'user_id', 'id')
                ->orWhere(function ($query) {
                    $query->whereNull('user_id')->orWhere('user_id', '>', 0);
                });
        } elseif ($this->isManager()) {

            $self = $this;

            $relation = $this->hasMany('Tobuli\Entities\Device', 'user_id', 'id')
                ->select('devices.*')
                ->orWhere(function ($query) {
                    $query->whereNull('devices.user_id')->orWhere('devices.user_id', '>', 0);
                })
                ->join('user_device_pivot', 'user_device_pivot.device_id', '=', 'devices.id')
                ->whereIn('user_device_pivot.user_id', function ($query) use ($self) {
                    $query
                        ->select('users.id')
                        ->from('users')
                        ->where('users.id', $self->id)
                        ->orWhere('users.manager_id', $self->id)
                    ;
                })
                ->distinct('devices.id')
            ;
        } else {
            $relation = $this->belongsToMany('Tobuli\Entities\Device', 'user_device_pivot', 'user_id', 'device_id');
        }

        return $relation->orderBy('devices.name', 'asc');
    }

    public function accessibleDevicesWithGroups()
    {
        if ($this->isAdmin() || $this->isGlobalManager()) {
            return $this->hasMany('Tobuli\Entities\Device', 'user_id', 'id')
                ->select('devices.*', 'user_device_pivot.group_id')
                ->orWhere(function ($query) {
                    $query->whereNull('devices.user_id')->orWhere('devices.user_id', '>', 0);
                })
                ->leftJoin('user_device_pivot', function ($join) {
                    $join->on('user_device_pivot.device_id', '=', 'devices.id')
                        ->where('user_device_pivot.user_id', '=', $this->id);
                })
                ->orderBy('devices.name', 'asc');
        }

        if ($this->isManager()) {
            return $this->hasMany('Tobuli\Entities\Device', 'user_id', 'id')
                ->select('devices.*', 'user_device_group.group_id')
                ->orWhere(function ($query) {
                    $query->whereNull('devices.user_id')->orWhere('devices.user_id', '>', 0);
                })
                ->join('user_device_pivot', 'user_device_pivot.device_id', '=', 'devices.id')
                ->whereIn('user_device_pivot.user_id', function ($query) {
                    $query
                        ->select('users.id')
                        ->from('users')
                        ->where('users.id', $this->id)
                        ->orWhere('users.manager_id', $this->id)
                    ;
                })
                ->leftJoin('user_device_pivot as user_device_group', function ($join) {
                    $join->on('user_device_group.device_id', '=', 'devices.id')
                        ->where('user_device_group.user_id', '=', $this->id);
                })
                ->distinct('devices.id');
        }

        return $this->belongsToMany('Tobuli\Entities\Device', 'user_device_pivot', 'user_id', 'device_id')
            ->withPivot('group_id')
            ->orderBy('devices.name', 'asc');
    }

    /** MotoTrack: device plans this user may buy (Admin -> Users -> Device plans); the app only lists these */
    public function devicePlans()
    {
        return $this->belongsToMany(DevicePlan::class, 'device_plan_user', 'user_id', 'device_plan_id');
    }

    public function devices() {
        return $this->belongsToMany('Tobuli\Entities\Device', 'user_device_pivot', 'user_id', 'device_id')
            ->withPivot(['group_id', 'active'])
            ->orderBy('name', 'asc');
    }

    /**
     * MotoTrack mobile API: the devices this user may see, by role (the same rule as the web panel's accessibleDevices()).
     *   Admin, Supervisor, National : every device of every region
     *   Manager (Reseller / Operator): the devices of himself and of the accounts under him (users.manager_id)
     *   Regional Head (group 7)       : the customers of his region, or only of his sub region when one is set
     *   everyone else                : only the devices on his own account
     * Returns a plain Device query (not a relation), so ->find($id) / ->pluck() / ->get() stay inside the rule.
     */
    public function apiDevices()
    {
        if ($this->isAdmin() || $this->isGlobalManager()) {
            return Device::query()->orderBy('devices.name', 'asc');
        }

        if ($this->isManager()) {
            $userId = (int) $this->id;
            return Device::query()
                ->where(function ($query) use ($userId) {
                    $query->where('devices.user_id', $userId)
                        ->orWhereIn('devices.id', function ($sub) use ($userId) {
                            $sub->select('user_device_pivot.device_id')
                                ->from('user_device_pivot')
                                ->whereIn('user_device_pivot.user_id', function ($users) use ($userId) {
                                    $users->select('users.id')
                                        ->from('users')
                                        ->where('users.id', $userId)
                                        ->orWhere('users.manager_id', $userId);
                                });
                        });
                })
                ->orderBy('devices.name', 'asc');
        }

        // MotoTrack: Regional Head. Sees the devices of the customers of his region; when a sub region is set on his
        // account, only the customers of that sub region. No region at all = only the devices on his own account.
        if ((int) $this->group_id === 7 && ((int) $this->region_id > 0 || (int) $this->sub_region_id > 0)) {
            $regionId = (int) $this->region_id;
            $subRegionId = (int) $this->sub_region_id;

            return Device::query()
                ->whereIn('devices.id', function ($sub) use ($regionId, $subRegionId) {
                    $sub->select('user_device_pivot.device_id')
                        ->from('user_device_pivot')
                        ->whereIn('user_device_pivot.user_id', function ($customers) use ($regionId, $subRegionId) {
                            $customers->select('users.id')->from('users')->where('users.group_id', 2);
                            if ($subRegionId > 0) {
                                $customers->where('users.sub_region_id', $subRegionId);
                            } else {
                                $customers->where('users.region_id', $regionId);
                            }
                        });
                })
                ->orderBy('devices.name', 'asc');
        }

        // MotoTrack: Sales sees the same vehicles as in the web staff panel (due customers of his region)
        if (\Staff\Roles::isSales($this)) {
            $ids = (new \Staff\Scope($this))->deviceIds();

            return Device::query()
                ->whereIn('devices.id', $ids ?: [0])
                ->orderBy('devices.name', 'asc');
        }

        return $this->devices();
    }

    public function devices_sms() {
        return $this->belongsToMany('Tobuli\Entities\Device', 'user_device_pivot', 'user_id', 'device_id')
            ->where('sim_number', '!=', '')
            ->withPivot(['group_id'])
            ->orderBy('name', 'asc');
    }

    public function drivers() {
        return $this->hasMany('Tobuli\Entities\UserDriver', 'user_id', 'id');
    }

    public function subusers() {
        return $this->hasMany('Tobuli\Entities\User', 'manager_id', 'id');
    }

    public function sms_templates() {
        return $this->hasMany('Tobuli\Entities\UserSmsTemplate', 'user_id', 'id');
    }

    public function geofences() {
        return $this->hasMany('Tobuli\Entities\Geofence', 'user_id', 'id');
    }
    
    public function geofenceGroups() {
        return $this->hasMany('Tobuli\Entities\GeofenceGroup', 'user_id', 'id');
    }

    public function deviceGroups(): HasMany
    {
        return $this->hasMany(DeviceGroup::class);
    }

    public function pois() {
        return $this->hasMany('Tobuli\Entities\Poi', 'user_id', 'id');
    }

    public function poiGroups() {
        return $this->hasMany('Tobuli\Entities\PoiGroup', 'user_id', 'id');
    }

    public function routes(): HasMany
    {
        return $this->hasMany(Route::class);
    }

    public function routeGroups(): HasMany
    {
        return $this->hasMany(RouteGroup::class);
    }

    public function forwards() {
        return $this->belongsToMany(Forward::class, 'user_forward', 'user_id', 'forward_id');
    }

    public function getPermissions()
    {
        $permissions = [];

        $defaultPermissions = LaravelConfig::get('permissions.list');

        foreach ($defaultPermissions as $name => $modes) {
            foreach($modes as $mode => $value) {
                $permissions[$name][$mode] = $this->perm($name, $mode);
            }
        }

        return $permissions;
    }

    public function perm($name, $mode) {
        $mode = trim($mode);
        $modes = LaravelConfig::get('permissions.modes');

        if (!array_key_exists($mode, $modes))
            die('Bad permission');

        if (is_null($this->permissions)) {
            $this->permissions = [];
            if (empty($this->billing_plan_id)) {
                $perms = DB::table('user_permissions')
                    ->select('name', 'view', 'edit', 'remove')
                    ->where('user_id', '=', $this->id)
                    ->get()
                    ->all();
            } else {
                $perms = DB::table('billing_plan_permissions')
                    ->select('name', 'view', 'edit', 'remove')
                    ->where('plan_id', '=', $this->billing_plan_id)
                    ->get()
                    ->all();
            }

            if (!empty($perms)) {
                $manager = $this->manager_id ? $this->manager : null;

                foreach ($perms as $perm) {
                    if ($manager) {
                        $this->permissions[$perm->name] = [
                            'view' => $perm->view && $manager->perm($perm->name, 'view'),
                            'edit' => $perm->edit && $manager->perm($perm->name, 'edit'),
                            'remove' => $perm->remove && $manager->perm($perm->name, 'remove')
                        ];
                    } else {
                        $this->permissions[$perm->name] = [
                            'view' => $perm->view,
                            'edit' => $perm->edit,
                            'remove' => $perm->remove
                        ];
                    }
                }
            }
        }

        // MotoTrack: per-report permissions (rpt_*). A user with no saved value keeps the old rule: he may open a report
        // when he may open reports at all (so nobody loses a report when these permissions are introduced).
        if (strpos($name, 'rpt_') === 0 && !array_key_exists($name, $this->permissions)) {
            $hasSavedReportPerms = (bool) array_filter(array_keys($this->permissions), function ($key) {
                return strpos((string) $key, 'rpt_') === 0;
            });

            // once the report permissions were saved for this user, a report that is not ticked is off
            if (!$hasSavedReportPerms) {
                return $mode === 'view' ? $this->perm('reports', 'view') : false;
            }
        }

        return (array_key_exists($name, $this->permissions) && array_key_exists($mode, $this->permissions[$name])) ? boolval($this->permissions[$name][$mode]) : false;
    }

    public static function getGodID()
    {
        return self::where('email', 'admin@server.com')->withoutGlobalScopes()->select('id')->first()->id ?? null;
    }

    public function isGod()
    {
        return $this->email == 'admin@server.com';
    }

    public function isAdmin()
    {
        return $this->group_id === 1;
    }

    public function isSupervisor()
    {
        return $this->group_id === 6;
    }

    public function isReseller()
    {
        return $this->group_id === 3;
    }

    public function isOperator()
    {
        return $this->group_id === 5;
    }

    /** National: works in the normal admin portal like a Manager, but over every region (not one region). */
    public function isNational()
    {
        return (int) $this->group_id === 9;
    }

    /** Supervisor or National: sees the devices and users of ALL regions. */
    public function isGlobalManager()
    {
        return $this->isSupervisor() || $this->isNational();
    }

    public function isManager()
    {
        return $this->isReseller() || $this->isOperator() || $this->isSupervisor() || $this->isNational();
    }

    public function isDemo()
    {
        return $this->group_id === 4;
    }

    public function canChangeAppearance()
    {
        return $this->isReseller();
    }

    public static function getManagerTopFirst($user_id)
    {
        $user_id = intval($user_id);

        return \Illuminate\Support\Facades\Cache::remember("user_manage_{$user_id}", 120, function() use ($user_id){
            return self::fromQuery("
                SELECT T2.*
                FROM (
                       SELECT
                         @r AS _id,
                         (SELECT @r := IF(group_id <> 3,manager_id,null) FROM users WHERE id = _id) AS manager_id,
                         @l := @l + 1 AS lvl
                       FROM
                         (SELECT @r := ?, @l := 0) vars,
                         users WHERE @r <> 0) T1
                  JOIN users T2
                    ON T1._id = T2.id
                ORDER BY T1.lvl DESC
            ", [$user_id])->first();
        });
    }

    public function scopeDemo($query)
    {
        return $query->where('group_id', 4);
    }

    public function scopeOperator($query)
    {
        return $query->where('group_id', 5);
    }

    public function isActive()
    {
        return $this->active;
    }

    public function isCapable()
    {
        return $this->isActive() && !$this->isExpired();
    }

    public function hasExpiration()
    {
        if (empty($this->subscription_expiration))
            return false;

        if ($this->subscription_expiration == '0000-00-00 00:00:00')
            return false;

        return true;
    }

    public function isExpiredWithoutExtra()
    {
        if ($this->isCorporateCustomer() || $this->isSubAccount())
            return false;

        if (!$this->hasExpiration())
            return false;

        if (strtotime($this->subscription_expiration) > time())
            return false;

        return true;
    }

    public function isExpired(): bool
    {
        if (!$this->isExpiredWithoutExtra()) {
            return false;
        }

        $extraTime = settings('main_settings.extra_expiration_time');

        return !$extraTime
            || \Carbon::parse($this->subscription_expiration)->addSeconds($extraTime)->getTimestamp() <= time();
    }

    public function isLoggedBefore()
    {
        if (empty($this->loged_at))
            return false;

        if ($this->loged_at == '0000-00-00 00:00:00')
            return false;

        return true;
    }
    
    public function canSendSMS()
    {
        if ( ! $this->perm('sms_gateway', 'view'))
            return false;

        if ( ! $this->sms_gateway)
            return false;

        return true;
    }

    public function can($ability, $entity, $property = null)
    {
        if (is_null($property)) {
            return policy($entity)->$ability($this, $entity);
        }

        return propertyPolicy($entity)->$ability($this, $entity, $property);
    }

    public function able($action)
    {
        return actionPolicy($action)
            ->able($this);
    }

    public function own($entity)
    {
        return policy($entity)->own($this, $entity);
    }

    public function hasDeviceLimit()
    {
        if ($this->isAdmin())
            return false;

        return ! is_null($this->devices_limit);
    }

    public function events()
    {
        return $this->hasMany(Event::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function taskSets(): HasMany
    {
        return $this->hasMany(TaskSet::class);
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    public function loginMethods()
    {
        return $this->hasMany(UserLoginMethod::class);
    }

    public function commandSchedules()
    {
        return $this->hasMany(CommandSchedule::class)->with('schedule')->latest();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Full name from the Client tab (first + last name), '' when not set.
     */
    public function getFullName(): string
    {
        $client = $this->client;

        return trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''));
    }

    /**
     * Shown instead of the email: "Name (phone)", or just the name / phone, email only as last fallback.
     */
    public function getDisplayName(): string
    {
        $name  = $this->getFullName();
        $phone = trim((string) $this->phone_number);

        if ($name !== '' && $phone !== '') {
            return "{$name} ({$phone})";
        }

        return $name !== '' ? $name : ($phone !== '' ? $phone : (string) $this->email);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function subRegion(): BelongsTo
    {
        return $this->belongsTo(SubRegion::class);
    }

    public function scopeIsExpiringAfter($query, int $days, bool $addExtra = true)
    {
        $dateFrom = Carbon::now();
        $dateTo = Carbon::now()->addDays($days);

        if ($addExtra && ($extraTime = settings('main_settings.extra_expiration_time'))) {
            $dateFrom->subSeconds($extraTime);
            $dateTo->subSeconds($extraTime);
        }

        return $this->excludeCorporateCustomers($query)
            ->where('subscription_expiration', '!=', '0000-00-00 00:00:00')
            ->where('subscription_expiration', '>=', $dateFrom)
            ->where('subscription_expiration', '<=', $dateTo);
    }

    public function scopeIsExpiredBefore($query, int $days, bool $addExtra = true)
    {
        $date = Carbon::now()->subDays($days);

        if ($addExtra && ($extraTime = settings('main_settings.extra_expiration_time'))) {
            $date->subSeconds($extraTime);
        }

        return $this->excludeCorporateCustomers($query)
            ->where('subscription_expiration', '!=', '0000-00-00 00:00:00')
            ->where('subscription_expiration', '<=', $date);
    }

    public function scopeUserAccessible(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->isSupervisor()) {
            return $query->where('users.group_id', '!=', 1);
        }

        // National: every customer of every region, and himself
        if ($user->isNational()) {
            return $query->where(function ($q) use ($user) {
                return $q->where('users.group_id', 2)->orWhere('users.id', $user->id);
            });
        }

        if ($user->isManager()) {
            return $query->where(function($q) use ($user) {
                return $q->where('users.manager_id', $user->id)->orWhere('id', $user->id);
            });
        }

        return $query->where('users.id', $user->id);
    }

    public function scopeUserTouchable(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('users.untouchable', 0)
            ->orWhere('users.id', $user->id)
        );
    }

    public function scopeUserControllable(Builder $query, User $user): Builder
    {
        return $query->userAccessible($user)->userTouchable($user);
    }

    public function filteredUnreadNotifications($filters = null)
    {
        $items = $this->unreadNotifications;

        if (! $filters) {
            $items->markAsRead();

            return $items;
        }

        $items = $items->filter(function($notification) use ($filters) {
            foreach ($filters as $field => $filterValue) {
                $equal = strpos($field, '!') !== 0;

                if (! $equal) {
                    $field = substr($field, 1);
                }

                $value = Arr::get($notification->toArray(), $field);

                if (! is_array($filterValue)) {
                    $filterValue = [$filterValue];
                }

                if ($equal XOR in_array($value, $filterValue)) {
                    return false;
                }
            }
            return true;
        });
        $items->markAsRead();

        return $items;
    }

    public function topBars()
    {
        $popups = (new NotificationService())->getPopups($this);

        return array_filter($popups, function($popup){
            return $popup['position'] == 'top';
        });
    }

    public function activate(BillingPlan $plan, $expirationDate)
    {
        $this->update([
            'billing_plan_id'         => $plan->id,
            'devices_limit'           => $plan->objects,
            'subscription_expiration' => $expirationDate,
        ]);
    }

    public function setExpirationDate($expirationDate)
    {
        $this->update([
            'subscription_expiration' => $expirationDate,
        ]);
    }

    public function renew($expirationDate)
    {
        $this->setExpirationDate($expirationDate);
    }

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        if ($emailTemplate = EmailTemplate::getTemplate('reset_password', $this)) {
            try {
                sendTemplateEmail($this->email, $emailTemplate, $token);
            } catch (\Exception $e) {
                Bugsnag::notifyException($e);
            }
        } else {
            $this->notify(new ResetPassword($token));
        }
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function markEmailAsVerified()
    {
        $this->email_verified_at = date('Y-m-d H:i:s');
        $this->save();
    }

    public function sendEmailVerificationNotification()
    {
        if (Cache::get('user_' . $this->id . '_verification_reminder')) {
            return;
        }

        /** @var EmailTemplate $emailTemplate */
        $emailTemplate = EmailTemplate::getTemplate('email_verification', $this);

        $token = sha1($this->email) . ';' . $this->id;

        $content = $emailTemplate->buildTemplate($token);

        dispatch(new SendEmailJob($this->email, $content['subject'], $content['body']));

        Cache::put('user_' . $this->id . '_verification_reminder', 60, self::VERIFY_EMAIL_TIMEOUT_MIN);
    }

    public function setLoginSecondaryCredentials(?UserSecondaryCredentials $credentials): self
    {
        $this->loginSecondaryCredentials = $credentials;

        return $this;
    }

    public function getLoginSecondaryCredentials(): ?UserSecondaryCredentials
    {
        return $this->loginSecondaryCredentials;
    }

    public function isMainLogin(): bool
    {
        return $this->loginSecondaryCredentials === null;
    }
}
