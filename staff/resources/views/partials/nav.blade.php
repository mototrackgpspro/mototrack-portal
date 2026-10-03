{{-- Top-right menu for Regional Head / Sales: account name + log out --}}
{!! parseNavigation([
    [
        'title'  => e(Auth::user()->email) . ' (' . e(\Staff\Roles::label(Auth::user())) . ') <i class="caret"></i>',
        'route'  => '',
        'childs' => [
            [
                'title'  => '<i class="icon logout"></i><span class="text">' . trans('global.log_out') . '</span>',
                'route'  => 'logout',
                'childs' => '',
            ],
        ],
    ],
], optional(Route::getCurrentRoute())->getName()) !!}
