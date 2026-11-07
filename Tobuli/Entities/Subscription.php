<?php namespace Tobuli\Entities;

use App\Exceptions\ResourseNotFoundException;
use Tobuli\Helpers\Payments\Payments;
use Exception;
use Carbon;
use Tobuli\Traits\Searchable;

class Subscription extends AbstractEntity
{
    use Searchable;

    protected $table = 'subscriptions';

    protected $fillable = [
        'user_id',
        'gateway',
        'gateway_id',
        'order_id',
        'expiration_date',
        'active'
    ];

    protected $searchable = [
        'user_id',
        'gateway',
        'gateway_id',
        'expiration_date',
    ];

    public function user()
    {
        return $this->hasOne('Tobuli\Entities\User', 'id', 'user_id');
    }

    public function order()
    {
        return $this->belongsTo('Tobuli\Entities\Order', 'order_id', 'id');
    }

    public function scopeSubscribable($query)
    {
        $not_subscribable = ['paydunya'];

        return $query->whereNotIn('gateway', $not_subscribable);
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }

    public function cancel()
    {
        $payments = new Payments($this->gateway);

        $payments->cancelSubscription($this);

        $this->update(['active' => 0]);
    }

    public function activateEntity($options = [])
    {
        $entity = $this->order->entity;

        if (! $entity) {
            throw new ResourseNotFoundException(trans('global.'.$this->order->plan_type));
        }

        $plan = $this->order->plan;

        if (! $plan) {
            throw new ResourseNotFoundException(trans('admin.billing_plan'));
        }

        $expirationDate = $this->calculateExpirationDate();
        $entity->activate($plan, $expirationDate);

        $this->update([
            'active'          => true,
            'expiration_date' => $expirationDate,
        ] + $options);

        $this->order->update([
            'paid_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function renew($expirationDate = null)
    {
        if (is_null($expirationDate)) {
            $expirationDate = $this->calculateExpirationDate();
        }

        if (! $this->isValidExpirationDate($expirationDate)) {
            throw new Exception('Invalid expiration date "'.$expirationDate.'"');
        }

        $this->order->entity->renew($expirationDate);

        $this->update([
            'active'          => true,
            'expiration_date' => $expirationDate,
        ]);
    }

    public function setExpirationDate($expirationDate)
    {
        $this->order->entity->setExpirationDate($expirationDate);

        $this->update([
            'expiration_date' => $expirationDate,
        ]);
    }

    private function isValidExpirationDate($expirationDate)
    {
        if (strtotime($expirationDate) === false) {
            return false;
        }

        $date = Carbon::parse($expirationDate);

        return $date->gt(Carbon::today())
            && Carbon::parse($this->expiration_date)->diffInDays($date, false) > -2;
    }

    private function calculateExpirationDate()
    {
        $entity = $this->order->entity;
        $plan = $this->order->plan;

        if (is_null($entity) || is_null($plan)) {
            throw new \Exception('Subscription not found for activation!');
        }

        if ($entity instanceof Device) {
            $startDate = $this->deviceRenewalStart($entity);
        } elseif (! $entity->isExpiredWithoutExtra() && $entity->plan_id == $plan->id) {
            $startDate = Carbon::parse($entity->expiration_date);
        } else {
            $startDate = Carbon::now();
        }

        return $plan->calculateExpirationDate($startDate);
    }

    /**
     * MotoTrack: a device renewal continues from the device's BILL DATE (the day of the month it expires on),
     * never from the day the payment was made.
     *  - still running: from the current expiry, so the days left are kept
     *    (the old check compared $device->plan_id, which devices do not have, so it always started from "now");
     *  - expired: from the last bill date on or before today, e.g. expired on the 5th and paid on the 7th
     *    -> from the 5th (5 Nov -> 5 Dec); expired on 5 March and paid on 7 Nov -> from 5 Nov;
     *  - no expiry date yet: from now.
     */
    private function deviceRenewalStart(Device $device): \Carbon\Carbon
    {
        $now = \Carbon\Carbon::now();

        if (! $device->hasExpireDate()) {
            return $now;
        }

        $expiry = \Carbon\Carbon::parse($device->expiration_date);

        if (! $device->isExpiredWithoutExtra()) {
            return $expiry;
        }

        // the bill date of this month (31st -> last day of a short month), or of last month when it is still ahead
        $billDay = $expiry->day;
        $start = $now->copy()->day(min($billDay, $now->daysInMonth))->setTime($expiry->hour, $expiry->minute, $expiry->second);

        if ($start->gt($now)) {
            $lastMonth = $now->copy()->startOfMonth()->subMonth();
            $start = $lastMonth->day(min($billDay, $lastMonth->daysInMonth))->setTime($expiry->hour, $expiry->minute, $expiry->second);
        }

        // never earlier than the old expiry
        return $start->lt($expiry) ? $expiry : $start;
    }
}
