{{-- Footer for the objects (map) page — same content as the admin layout footer (without the server IP). --}}
<style>
    .mt-map-footer{
        position:fixed;
        left:0; right:0; bottom:0;
        height:34px;
        line-height:34px;
        padding:0 20px;
        background:#fff;
        border-top:1px solid #eceef2;
        font-size:11.5px;
        color:#8a94a6;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:ellipsis;
        z-index:1002;
    }
    /* keep the map-page panels above the footer */
    #adminRail,
    #usersPanel,
    #sidebar{ bottom:34px !important; }
    #mapWrap{ height:calc(100% - 34px) !important; }
    #bottombar{ bottom:34px !important; }
</style>

<div class="mt-map-footer">
    {{ date('Y') }} &copy; {{ Appearance::getSetting('server_name') }}
    | v{{ config('tobuli.version') }}
    @if (Auth::User()->isAdmin())
        @if ( $limit = CustomFacades\Server::getDeviceLimit())
            | {{ "1-$limit " . strtolower(trans('front.objects')) }}
        @endif

        | {{ trans('front.last_update') }}: {{ Formatter::time()->human(CustomFacades\Server::lastUpdate()) }}

        @if (CustomFacades\Server::isSpacePercentageWarning())
            | <i style="color: red;">Server disk space is almost full</i>
        @endif

        @foreach(CustomFacades\Server::getMessages() as $message)
            | {!! $message !!}
        @endforeach
    @endif
</div>
