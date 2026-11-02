<?php

namespace App\ErpApi\Models;

use Illuminate\Database\Eloquent\Model;
use Tobuli\Entities\User;

class ErpClient extends Model
{
    protected $table = 'erp_api_clients';

    protected $guarded = [];

    protected $hidden = ['client_secret_hash', 'webhook_secret'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tokens()
    {
        return $this->hasMany(ErpToken::class, 'client_pk');
    }
}
