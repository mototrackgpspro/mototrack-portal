<?php

namespace Tobuli\Scopes;

use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class GodUserScope implements Scope
{
    public function apply(Builder $builder, Model $model)
    {
        // Hide only the god admin. Users without an email (phone-only) must stay visible:
        // "email != 'x'" is NULL for NULL emails in SQL, which used to hide them everywhere.
        $builder->where(function (Builder $q) {
            $q->whereNull('users.email')
              ->orWhere('users.email', '!=', 'admin@server.com');
        });
    }

    public function remove(Builder $builder, Model $model)
    {
        return $builder;
    }
}
