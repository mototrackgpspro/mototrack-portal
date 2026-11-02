<?php

namespace App\ErpApi\Models;

use Illuminate\Database\Eloquent\Model;

class ErpToken extends Model
{
    protected $table = 'erp_api_tokens';

    protected $guarded = [];

    public function client()
    {
        return $this->belongsTo(ErpClient::class, 'client_pk');
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
