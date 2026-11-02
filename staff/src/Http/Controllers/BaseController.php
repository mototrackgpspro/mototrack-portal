<?php

namespace Staff\Http\Controllers;

use App\Http\Controllers\Controller;
use Staff\Roles;
use Staff\Scope;

abstract class BaseController extends Controller
{
    /** @var Scope */
    protected $scope;

    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            $this->scope = new Scope($this->user);

            view()->share('staffScope', $this->scope);
            view()->share('staffRole', Roles::label($this->user));
            view()->share('isHead', Roles::isRegionalHead($this->user));
            view()->share('isSales', Roles::isSales($this->user));
            view()->share('canEdit', Roles::canEdit($this->user));

            return $next($request);
        });
    }

    /** Formats a UTC database time in the staff user's timezone. */
    protected static function human($time): string
    {
        if (empty($time) || substr((string) $time, 0, 4) === '0000') {
            return '-';
        }

        try {
            return \Formatter::time()->human($time);
        } catch (\Throwable $e) {
            return (string) $time;
        }
    }
}
