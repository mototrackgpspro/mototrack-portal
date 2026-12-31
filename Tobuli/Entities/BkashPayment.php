<?php namespace Tobuli\Entities;

/**
 * One payment at bKash (one row, also when it pays for several vehicles).
 *
 * status: created    the customer was sent to bKash
 *         cancelled  the customer came back with "cancel" (still checked at bKash)
 *         failed     bKash refused it, or it could not be started (still checked at bKash)
 *         mismatch   bKash took another amount than the orders: nothing renewed, a person must look
 *         paid       bKash took the money, not every vehicle is renewed yet
 *         renewed    done
 */
class BkashPayment extends AbstractEntity
{
    const UNPAID = ['created', 'cancelled', 'failed'];

    protected $table = 'bkash_payments';

    protected $fillable = [
        'transaction_id', 'payment_id', 'trx_id', 'user_id', 'environment', 'amount', 'status', 'payer', 'message',
        'executed_at', 'paid_at',
    ];

    public function isPaid(): bool
    {
        return in_array($this->status, ['paid', 'renewed'], true);
    }
}
