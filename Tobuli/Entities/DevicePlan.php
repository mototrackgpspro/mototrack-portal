<?php namespace Tobuli\Entities;

use Illuminate\Database\Eloquent\Builder;
use Tobuli\Helpers\Templates\Builders\DevicePlanTemplate;
use Tobuli\Traits\Orderable;

class DevicePlan extends AbstractEntity
{
    use Orderable {
        calculateExpirationDate as baseCalculateExpirationDate;
    }

    protected static DevicePlanTemplate $templateBuilder;

    protected $table = 'device_plans';

    protected $fillable = [
        'title',
        'price',
        'duration_type',
        'duration_value',
        'description',
        'active',
        'template',
        // MotoTrack offers
        'regular_price',     // price before discount (what the customer would normally pay)
        'discount_percent',  // e.g. 10 = 10 % off; `price` is the amount the customer really pays
        'bonus_value',       // free months given with this plan, e.g. Yearly Plan + 1 free month
    ];

    /** MotoTrack: number of free months given with this plan (0 = none). */
    public function getFreeMonthsAttribute(): int
    {
        return max(0, (int) ($this->attributes['bonus_value'] ?? 0));
    }

    /**
     * MotoTrack: plan duration + free months, e.g. Yearly Plan (1 year) + 1 free month = 13 months.
     * Used whenever a subscription is activated or extended (web, app, payment links, admin).
     */
    public function calculateExpirationDate($startDate)
    {
        // MotoTrack: months and years never spill into the next month (31 Jan + 1 month = 28/29 Feb, not 2-3 March),
        // the same as Amar Team (MyTeam) counts its paid-through date, so both systems give the same expiry
        $expiration = \Carbon\Carbon::parse($startDate);

        switch ($this->duration_type) {
            case 'days':
                $expiration->addDays((int) $this->duration_value);
                break;
            case 'months':
                $expiration->addMonthsNoOverflow((int) $this->duration_value);
                break;
            case 'years':
                $expiration->addYearsNoOverflow((int) $this->duration_value);
                break;
            default:
                $expiration = \Carbon\Carbon::parse($this->baseCalculateExpirationDate($expiration));
        }

        if ($this->free_months > 0) {
            $expiration->addMonthsNoOverflow($this->free_months);
        }

        return $expiration->toDateTimeString();
    }

    /** MotoTrack: works out `price` from the regular price and the discount, for the admin form. */
    public static function priceAfterDiscount($regularPrice, $discountPercent): float
    {
        $regularPrice = max(0, (float) $regularPrice);
        $discountPercent = min(100, max(0, (float) $discountPercent));

        return round($regularPrice * (100 - $discountPercent) / 100, 2);
    }

    public function hasDiscount(): bool
    {
        return (float) $this->discount_percent > 0 && (float) $this->regular_price > (float) $this->price;
    }

    /** "10% off · 1 month free", or null when the plan has no offer */
    public function getOfferTextAttribute(): ?string
    {
        $parts = [];

        if ($this->hasDiscount()) {
            $parts[] = rtrim(rtrim(number_format((float) $this->discount_percent, 2, '.', ''), '0'), '.') . '% off';
        }

        if ($this->free_months > 0) {
            $parts[] = $this->free_months . ($this->free_months === 1 ? ' month free' : ' months free');
        }

        return $parts ? implode(' · ', $parts) : null;
    }

    public function deviceTypes()
    {
        return $this->belongsToMany(DeviceType::class);
    }

    public function getDurationTextAttribute()
    {
        return $this->duration_value.' '.self::getDurationType($this->duration_type);
    }

    public static function getDurationTypes()
    {
        return [
            'days' => trans('front.days'),
            'months' => trans('front.months'),
            'years' => trans('front.years'),
        ];
    }

    public static function getDurationType($type)
    {
        return self::getDurationTypes()[$type] ?? null;
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }

    /** MotoTrack: users this plan is assigned to (Admin -> Users -> Device plans) */
    public function users()
    {
        return $this->belongsToMany(User::class, 'device_plan_user', 'device_plan_id', 'user_id');
    }

    /**
     * MotoTrack: the plans this user may see and buy (app plan list and app checkout):
     *  - admin and manager (reseller, operator, supervisor): every plan
     *  - normal user with active plans assigned (Admin -> Users -> Device plans): only those plans
     *  - normal user with no active plan assigned: every plan
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->isAdmin() || $user->isManager()) {
            return $query;
        }

        $hasAssignedPlans = $user->devicePlans()->where('device_plans.active', 1)->exists();

        if (!$hasAssignedPlans) {
            return $query;
        }

        return $query->whereHas('users', function (Builder $q) use ($user) {
            $q->where('users.id', $user->id);
        });
    }

    public function scopeForDevice($query, Device $device)
    {
        $query->where(function(Builder $q) use ($device) {
            $q->whereHas('deviceTypes', function (Builder $q) use ($device) {
                $q->where('id', $device->device_type_id);
            });
            $q->orWhereDoesntHave('deviceTypes');
        });
    }

    public function formatDuration()
    {
        if ($this->duration_value > 1)
            return $this->duration_value . " " . self::getDurationType($this->duration_type);

        switch ($this->duration_type) {
            case 'days':
                return trans('front.daily');
            case 'months':
                return trans('front.monthly');
            case 'years':
                return trans('front.yearly');
            default:
                return null;
        }
    }

    public function formatPriceDuration()
    {
        return settings('currency.symbol') . $this->price . ' / ' . $this->formatDuration();
    }

    public function buildTemplate(string $submitUrl): ?string
    {
        if (!config('addon.plan_templates')) {
            return null;
        }

        $template = (object)['title' => '', 'note' => $this->template];

        $data = $this->toArray();
        $data['submit_url'] = $submitUrl;

        return self::getTemplateBuilder()->buildTemplate($template, $data)['body'];
    }

    protected static function getTemplateBuilder(): DevicePlanTemplate
    {
        return self::$templateBuilder ?? (self::$templateBuilder = new DevicePlanTemplate());
    }
}
