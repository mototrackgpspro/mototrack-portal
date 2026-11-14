@extends('Frontend.Layouts.modal')

@section('modal_class', 'modal-lg')

@section('title')
    <span class="mt-title-icon"><i class="fa fa-user-secret"></i></span>
    <span class="mt-title-text">
        Edit staff
        <small>{{ $item->username }}</small>
    </span>
@stop

@section('body')
{!! Form::open(['route' => 'admin.clients.update_staff', 'method' => 'PUT', 'autocomplete' => 'off']) !!}
{!! Form::hidden('id', $item->id) !!}

<div class="mt-section">
    <div class="mt-section-head">
        <span class="mt-section-icon"><i class="fa fa-id-card-o"></i></span>
        <div>
            <div class="mt-section-title">Staff details</div>
            <div class="mt-section-sub">Name and login</div>
        </div>
        <div class="mt-head-right">
            <div class="form-group">
                <div class="checkbox mt-active-pill">
                    {!! Form::hidden('active', 0) !!}
                    {!! Form::checkbox('active', 1, (bool) $item->active) !!}
                    {!! Form::label(null, trans('validation.attributes.active')) !!}
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('client[first_name]', trans('validation.attributes.first_name') . ' <span class="text-danger">*</span>:', [], false) !!}
                {!! Form::text('client[first_name]', optional($item->client)->first_name, ['class' => 'form-control']) !!}
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('client[last_name]', trans('validation.attributes.last_name') . ' <span class="text-danger">*</span>:', [], false) !!}
                {!! Form::text('client[last_name]', optional($item->client)->last_name, ['class' => 'form-control']) !!}
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('username', 'Username*:') !!}
                {!! Form::text('username', $item->username, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('phone_number', trans('validation.attributes.phone_number') . '*:') !!}
                {!! Form::text('phone_number', $item->phone_number, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('email', trans('validation.attributes.email') . ':') !!}
                {!! Form::text('email', $item->email, ['class' => 'form-control', 'autocomplete' => 'off']) !!}
            </div>
        </div>
    </div>
</div>

<div class="mt-section">
    <div class="mt-section-head">
        <span class="mt-section-icon"><i class="fa fa-sitemap"></i></span>
        <div>
            <div class="mt-section-title">Role</div>
            <div class="mt-section-sub">What this person does. Region is needed for Manager, Regional Head and Sales.</div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('staff_role_id', 'Role*:') !!}
                {!! Form::select('role_id', ['' => '-- Select --'] + $roles, (int) $item->group_id, ['class' => 'form-control', 'id' => 'staff_role_id']) !!}
            </div>
        </div>
    </div>

    <div class="row" id="staff-region-row" style="display:none;position:relative;z-index:10;">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('staff_region_id', 'Region*:') !!}
                {!! Form::select('region_id', $regions, $item->region_id, ['class' => 'form-control', 'id' => 'staff_region_id']) !!}
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('staff_sub_region_id', 'Sub Regions:') !!}
                {!! Form::select('sub_region_ids[]', $subRegions, $selectedSubRegions, ['class' => 'form-control', 'id' => 'staff_sub_region_id', 'multiple' => 'multiple', 'data-live-search' => 'true', 'data-selected-text-format' => 'count > 2', 'title' => '-- Select --']) !!}
            </div>
        </div>
    </div>
</div>

<div class="mt-section" id="staff-perms-section" style="display:none">
    <div class="mt-section-head">
        <span class="mt-section-icon"><i class="fa fa-key"></i></span>
        <div>
            <div class="mt-section-title">Permissions</div>
            <div class="mt-section-sub">Tick what this staff member may view, edit and delete</div>
        </div>
    </div>
    <div id="staff-perms" style="max-height:320px;overflow:auto"></div>
</div>

<div class="mt-section" id="staff-fixed-note" style="display:none">
    <div class="text-muted">Regional Head and Sales use their own staff panel (<code>/staff</code>) with fixed permissions, so there is nothing to tick.</div>
</div>

<div class="mt-section">
    <div class="mt-section-head">
        <span class="mt-section-icon"><i class="fa fa-lock"></i></span>
        <div>
            <div class="mt-section-title">{{ trans('admin.password_change') }}</div>
            <div class="mt-section-sub">Leave both boxes empty to keep the current password</div>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('password', trans('validation.attributes.password') . ':') !!}
                <div class="input-group">{!! Form::password('password', ['class' => 'form-control', 'id' => 'staff_password', 'autocomplete' => 'new-password']) !!}<span class="input-group-btn"><button type="button" class="btn btn-default" tabindex="-1" title="Show / hide password" id="staff-pw-eye"><i class="fa fa-eye"></i></button></span></div>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('password_confirmation', trans('validation.attributes.password_confirmation') . ':') !!}
                <div class="input-group">{!! Form::password('password_confirmation', ['class' => 'form-control', 'id' => 'staff_password2', 'autocomplete' => 'new-password']) !!}<span class="input-group-btn"><button type="button" class="btn btn-default" tabindex="-1" id="staff-pw-gen" title="Make a random password"><i class="fa fa-magic"></i></button></span></div>
            </div>
        </div>
    </div>
    <small class="help-block">The wand fills a random password in both boxes and shows it, so you can copy it. Give the new password to the staff member.</small>

</div>

{!! Form::close() !!}

<script>
    $(function () {
        var $m = $('#clients_create_staff');
        var regionRoles = ['3', '7', '8'];
        var permRoles = ['3', '5', '6', '9'];
        var permsUrl = '{{ route("admin.clients.get_permissions_table") }}';
        var origRole = '{{ (int) $item->group_id }}';
        var userId = '{{ $item->id }}';

        function syncRole() {
            var r = String($('#staff_role_id').val() || '');
            $('#staff-region-row').toggle(regionRoles.indexOf(r) !== -1);
            $('#staff-fixed-note').toggle(r === '7' || r === '8');

            if (permRoles.indexOf(r) !== -1) {
                $('#staff-perms-section').show();
                $('#staff-perms').html('<div class="text-muted" style="padding:8px">Loading...</div>')
                    .load(permsUrl + '?' + (r === origRole ? 'user_id=' + encodeURIComponent(userId) : 'group_id=' + encodeURIComponent(r)), function () {
                        if (typeof checkPerms === 'function') { try { checkPerms(); } catch (e) {} }
                    });
            } else {
                $('#staff-perms-section').hide();
                $('#staff-perms').empty();
            }
        }

        $('#staff_role_id').on('change', syncRole);
        syncRole();
        if ($('#staff_region_id').val()) { $('#staff-region-row').toggle(regionRoles.indexOf(String($('#staff_role_id').val())) !== -1); }

        $('#staff_region_id').on('change', function () {
            var $sub = $('#staff_sub_region_id');
            $sub.html('');
            if ($.fn.selectpicker) { try { $sub.selectpicker('refresh'); } catch (e) {} }
            if (!$(this).val()) return;
            $.get('{{ route("admin.clients.get_sub_regions") }}', {region_id: $(this).val()}, function (data) {
                $.each(data, function (id, title) { $sub.append('<option value="' + id + '">' + title + '</option>'); });
                if ($.fn.selectpicker) { try { $sub.selectpicker('refresh'); } catch (e) {} }
            });
        });

        $('#staff-pw-eye').on('click', function () {
            var i = document.getElementById('staff_password'), j = document.getElementById('staff_password2');
            var show = i.type === 'password';
            i.type = j.type = show ? 'text' : 'password';
            this.firstChild.className = show ? 'fa fa-eye-slash' : 'fa fa-eye';
        });

        $('#staff-pw-gen').on('click', function () {
            var chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789', pw = '', arr = new Uint32Array(12);
            (window.crypto || window.msCrypto).getRandomValues(arr);
            for (var k = 0; k < arr.length; k++) { pw += chars.charAt(arr[k] % chars.length); }
            var i = document.getElementById('staff_password'), j = document.getElementById('staff_password2');
            i.value = j.value = pw;
            i.type = j.type = 'text';
            $('#staff-pw-eye').find('i').attr('class', 'fa fa-eye-slash');
        });
    });
</script>
@stop

@section('buttons')
    <button type="button" class="btn btn-action" data-submit="modal">{!! trans('global.save') !!}</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!! trans('global.cancel') !!}</button>
@stop
