<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tobuli\Helpers\Payments\Gateways\BkashGateway;

/**
 * MotoTrack: when an answer of bKash counts as paid. Pure PHP, no database.
 */
class BkashAnswerTest extends TestCase
{
    private function judge(array $change = []): string
    {
        return BkashGateway::judge($change + [
            'transactionStatus'     => 'Completed',
            'trxID'                 => 'CK1',
            'amount'                => '500.00',
            'currency'              => 'BDT',
            'merchantInvoiceNumber' => 'MOTO-1-a',
        ], 500.0, 'MOTO-1-a');
    }

    public function test_completed_for_our_amount_and_invoice_is_paid()
    {
        $this->assertSame('paid', $this->judge());
    }

    public function test_another_amount_invoice_or_currency_is_never_paid()
    {
        $this->assertSame('mismatch', $this->judge(['amount' => '499.00']));
        $this->assertSame('mismatch', $this->judge(['merchantInvoiceNumber' => 'MOTO-2-b']));
        $this->assertSame('mismatch', $this->judge(['currency' => 'USD']));
    }

    public function test_not_completed_is_not_paid()
    {
        $this->assertSame('not_paid', $this->judge(['transactionStatus' => 'Initiated']));
        $this->assertSame('not_paid', $this->judge(['trxID' => '']));
    }

    public function test_no_answer_is_unknown_not_unpaid()
    {
        $this->assertSame('unknown', BkashGateway::judge(null, 500.0, 'MOTO-1-a'));
        $this->assertSame('unknown', $this->judge(['amount' => null]));
    }
}
