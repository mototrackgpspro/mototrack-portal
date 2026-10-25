<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SetCurrencySymbolToTaka extends Migration
{
    /**
     * The currency symbol comes from settings('currency.symbol'): config/tobuli.php, overridden by the
     * "currency" row of the configs table when it was saved from the admin panel.
     * Change a saved "$" to the taka sign; any other saved symbol is left as it is.
     *
     * @return void
     */
    public function up()
    {
        $this->replaceSymbol('$', '৳');
    }

    /**
     * @return void
     */
    public function down()
    {
        $this->replaceSymbol('৳', '$');
    }

    private function replaceSymbol(string $from, string $to): void
    {
        if (! Schema::hasTable('configs')) {
            return;
        }

        $row = DB::table('configs')->where('title', 'currency')->first();

        if (! $row) {
            return;
        }

        $value = @unserialize($row->value);

        if (! is_array($value) || ($value['symbol'] ?? null) !== $from) {
            return;
        }

        $value['symbol'] = $to;

        DB::table('configs')->where('title', 'currency')->update(['value' => serialize($value)]);

        // settings are cached for 15 minutes per group
        Cache::forget('settings.currency');
    }
}
