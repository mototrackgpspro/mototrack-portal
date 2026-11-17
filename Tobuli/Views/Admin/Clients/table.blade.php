<div class="table_error"></div>
<div class="table-responsive">
    <table class="table table-list" data-toggle="multiCheckbox">
        <thead>
        <tr>
            {!! tableHeaderCheckall([
                'do_destroy' => trans('admin.delete_selected'),
                'set_active' => trans('admin.activate_selected'),
                'set_inactive' => trans('admin.inactivate_selected'),
            ]) !!}
            {!! tableHeaderSort($items->sorting, 'active', NULL) !!}
            {!! tableHeaderSort($items->sorting, 'phone_number', trans('validation.attributes.name') . ' / ' . trans('validation.attributes.phone_number')) !!}
            @if (Auth::User()->isAdmin())
                {!! tableHeaderSort($items->sorting, 'group_id') !!}
                {!! tableHeaderSort($items->sorting, 'manager_id', trans('validation.attributes.manager_id')) !!}
            @endif
            {!! tableHeaderSort($items->sorting, 'devices_count', trans('front.devices')) !!}
            @if (Auth::User()->isAdmin())
                {!! tableHeaderSort($items->sorting, 'subusers_count', trans('admin.subusers')) !!}
            @endif
            {!! tableHeaderSort($items->sorting, 'devices_limit') !!}
            {!! tableHeaderSort($items->sorting, 'subscription_expiration', trans('validation.attributes.expiration_date')) !!}
            {!! tableHeaderSort($items->sorting, 'loged_at') !!}
            {!! tableHeader('admin.actions', 'style="text-align: right;"') !!}
        </tr>
        </thead>

        <tbody>
        @if (count($collection = $items->getCollection()))
            @foreach ($collection as $item)
                <tr>
                    <td>
                        <div class="checkbox">
                            <input type="checkbox" value="{!! $item->id !!}">
                            <label></label>
                        </div>
                    </td>
                    @php
                        $__devCount = (int) $item->devices_count;
                        $__limit    = is_null($item->devices_limit) ? null : (int) $item->devices_limit;
                        $__pctUsed  = $__limit ? min(100, round($__devCount / max(1, $__limit) * 100)) : 0;
                        $__expState = 'inf';
                        if ($item->hasExpiration()) {
                            $__expTs = strtotime($item->subscription_expiration);
                            $__expState = !$__expTs ? 'ok' : ($__expTs < time() ? 'exp' : ($__expTs < time() + 7 * 86400 ? 'soon' : 'ok'));
                        }
                    @endphp
                    <td>
                        @if ($item->trashed())
                            {{-- MotoTrack: deleted user --}}
                            <span class="u-pill off" title="{{ $item->deleted_reason }}">Deleted</span>
                            <span class="u-sub" style="font-size:11px;color:#6b7280;">{{ $item->deleted_at ? \Carbon\Carbon::parse($item->deleted_at)->format('Y-m-d H:i') : '' }}</span>
                        @else
                        <span class="u-pill {{ $item->active ? 'on' : 'off' }}">
                            {{ $item->active ? trans('validation.attributes.active') : 'Inactive' }}
                        </span>
                        @endif
                    </td>
                    <td>
                        <div class="u-user">
                            @php
                                $__name  = $item->getFullName();
                                $__title = $__name !== '' ? $__name : ($item->phone_number ?: $item->email);
                            @endphp
                            <span class="u-avatar {{ $item->group_id == 1 ? 'admin' : '' }}">{{ mb_strtoupper(mb_substr((string) $__title, 0, 1)) }}</span>
                            <span class="u-email">{{ $__title }}
                                @if ($__name !== '' && !empty($item->phone_number))<span class="u-sub"><i class="fa fa-phone"></i> {{ $item->phone_number }}</span>@endif
                            </span>
                        </div>
                    </td>
                    @if (Auth::User()->isAdmin())
                        <td>
                            <span class="u-group g{{ $item->group_id }}">{!! trans('admin.group_'.$item->group_id) !!}</span>
                        </td>
                        <td>
                            {{ $item->manager ? $item->manager->getDisplayName() : '' }}
                        </td>
                    @endif
                    <td>
                        <span class="u-count {{ $__devCount ? '' : 'zero' }}">{{ $__devCount }}</span>
                    </td>
                    @if (Auth::User()->isAdmin())
                        <td>
                            <span class="u-count {{ $item->subusers_count ? '' : 'zero' }}">{{ $item->subusers_count }}</span>
                        </td>
                    @endif
                    <td>
                        <div class="u-limit">
                            @if (is_null($__limit))
                                <small>{{ $__devCount }} <em>/ {!! trans('front.unlimited') !!}</em></small>
                                <div class="u-bar"><i style="width:100%;opacity:.25;background:#6366f1"></i></div>
                            @else
                                <small>{{ $__devCount }} <em>/ {{ $__limit }}</em></small>
                                <div class="u-bar"><i class="{{ $__pctUsed >= 100 ? 'full' : ($__pctUsed >= 80 ? 'warn' : '') }}" style="width:{{ $__pctUsed }}%"></i></div>
                            @endif
                            @if (!empty($item->billing_plan))<small><em>{{ $item->billing_plan->title }}</em></small>@endif
                        </div>
                    </td>
                    <td>
                        <span class="u-date {{ $__expState }}">
                            @if ($item->hasExpiration())
                                <i class="fa {{ $__expState == 'exp' ? 'fa-exclamation-circle' : 'fa-calendar' }}"></i>{!! Formatter::time()->human($item->subscription_expiration) !!}
                            @else
                                <i class="fa fa-check-circle"></i>{!! trans('front.unlimited') !!}
                            @endif
                        </span>
                    </td>
                    <td>
                        @php $__login = Formatter::time()->human($item->loged_at); @endphp
                        <span class="u-date {{ $__login === '-' ? 'never' : '' }}"><i class="fa fa-clock-o"></i>{!! $__login === '-' ? 'Never' : $__login !!}</span>
                    </td>
                    <td class="actions">
                        @php
                            $isDeleted = $item->trashed();
                            $canEdit = !$isDeleted && auth()->user()->can('edit', $item);
                            $canLogin = !$isDeleted && auth()->user()->can('login_as', $item);
                            $canRemove = !$isDeleted && auth()->user()->id != $item->id && auth()->user()->can('remove', $item);
                            $canRestore = $isDeleted && auth()->user()->can('remove', $item);
                        @endphp

                        @if($canRestore)
                            {{-- MotoTrack: bring a deleted user back --}}
                            <a href="javascript:" class="btn btn-xs btn-success js-user-restore" data-url="{{ route('admin.clients.restore', $item->id) }}" style="border-radius:8px;">
                                <i class="fa fa-undo"></i> Restore
                            </a>
                        @endif

                        @if($canEdit || $canLogin || $canRemove)
                            <div class="btn-group dropdown droparrow" data-position="fixed">
                                <i class="btn icon edit" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true"></i>
                                <ul class="dropdown-menu">
                                    @if($canEdit)
                                        <li>
                                            <a href="javascript:" data-modal="{!! $section !!}_edit" data-url="{!! route("admin.{$section}.edit", $item->id) !!}">
                                                {!! trans('global.edit') !!}
                                            </a>
                                        </li>
                                    @endif

                                    @if($canLogin)
                                        <li>
                                            <a href="javascript:" data-modal="{!! $section !!}_login_as" data-url="{!! route("admin.{$section}.login_as", $item->id) !!}">
                                                {!! trans('front.login_as') !!}
                                            </a>
                                        </li>
                                    @endif

                                    @if($canRemove)
                                        <li>
                                            <a href="javascript:" data-modal="{!! $section !!}_delete" data-url="{!! route("admin.{$section}.do_destroy", ['id' => [$item->id]]) !!}">
                                                {!! trans('global.delete') !!}
                                            </a>
                                        </li>
                                    @endif
                                </ul>
                            </div>
                        @endif
                        <i class="btn icon ico-arrow-down"
                           type="button"
                           data-url="{{ route('admin.clients.get_devices', $item->id) }}"
                           data-toggle="collapse"
                           data-target="#user-devices-{{ $item->id }}">
                        </i>
                    </td>
                </tr>
                <tr class="row-table-inner">
                    <td colspan="13" id="user-devices-{{ $item->id }}" aria-expanded="false" class="collapse"></td>
                </tr>
            @endforeach
        @else
            <tr class="">
                <td class="no-data" colspan="13">
                    {!! trans('admin.no_data') !!}
                </td>
            </tr>
        @endif
        </tbody>
    </table>
</div>

@include('admin::Layouts.partials.pagination', ['limitChoice' => 1])