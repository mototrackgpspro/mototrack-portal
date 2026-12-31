@extends('Admin.Layouts.default')

@section('content')
    <div class="row">
        <div class="col-lg-12 col-sm-12">
            @if (Session::has('billing_success'))
                <div class="alert alert-success">
                    {!! Session::get('billing_success') !!}
                </div>
            @endif
            @if (Session::has('billing_errors'))
                <div class="alert alert-danger">
                    <ul>
                        <?php $errors = is_array(Session::get('billing_errors')) ?
                            Session::get('billing_errors') : Session::get('billing_errors')->all(); ?>

                        @foreach ($errors as $error)
                            <li>{!! $error !!}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>

    {{-- MotoTrack: DGePay, bKash and Nagad on / off, their merchant keys and the default payment method (website and apps) --}}
    <div class="row">
        <div class="col-lg-12 col-sm-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <div class="panel-title">MotoTrack payment methods (website and mobile apps)</div>
                </div>
                <form method="POST" action="{{ route('admin.billing.gateways.payment_options') }}" autocomplete="off">
                    {{ csrf_field() }}
                    <div class="panel-body">
                        <div class="row">
                            @foreach($methods as $key => $name)
                                <?php $isReady = in_array($key, $readyMethods, true); $saved = $savedKeys[$key] ?? []; ?>
                                <div class="col-md-4">
                                    <h4>{{ $name }}</h4>
                                    <div class="checkbox">
                                        <input type="hidden" name="{{ $key }}_active" value="0">
                                        <input type="checkbox" name="{{ $key }}_active" value="1" id="{{ $key }}_active" {{ $switches[$key] ? 'checked' : '' }}>
                                        <label for="{{ $key }}_active">Active</label>
                                    </div>
                                    @if (!$isReady)
                                        <p class="help-block">Payment not built yet: customers do not see {{ $name }} even when it is active. The keys are saved for later.</p>
                                    @elseif ($key === 'bkash')
                                        <p class="help-block">Sandbox: only the test accounts below see bKash in the app; a test payment is not real money but renews the vehicle. Live: every customer sees it.</p>
                                        @if ($isBkashVerified)
                                            <p class="text-success"><b>Keys accepted by bKash.</b></p>
                                        @elseif (!empty($saved['app_key']))
                                            <p class="text-danger"><b>Keys not accepted by bKash yet: payments do not work.</b> Only the test accounts see bKash (sandbox), customers do not. Tick Active and save to check the keys.</p>
                                        @endif
                                    @else
                                        <p class="help-block">Keys are in the server's .env file. Off: Renew / Recharge / Pay are hidden in the apps.</p>
                                    @endif

                                    @if (isset($credentials[$key]))
                                        <div class="form-group">
                                            <label for="{{ $key }}_environment">Environment</label>
                                            <select name="{{ $key }}[environment]" id="{{ $key }}_environment" class="form-control">
                                                <option value="sandbox" {{ ($saved['environment'] ?? 'sandbox') === 'sandbox' ? 'selected' : '' }}>Sandbox</option>
                                                <option value="live" {{ ($saved['environment'] ?? '') === 'live' ? 'selected' : '' }}>Live</option>
                                            </select>
                                        </div>
                                        @foreach($credentials[$key] as $field => $info)
                                            <div class="form-group">
                                                <label for="{{ $key }}_{{ $field }}">{{ $info['label'] }}</label>
                                                @if ($info['secret'])
                                                    {{-- a secret is never shown again; leave empty to keep the saved one --}}
                                                    <input type="password" name="{{ $key }}[{{ $field }}]" id="{{ $key }}_{{ $field }}" class="form-control" value=""
                                                           placeholder="{{ !empty($saved[$field]) ? 'Saved - leave empty to keep' : '' }}" autocomplete="new-password">
                                                @elseif (in_array($field, ['public_key'], true))
                                                    <textarea name="{{ $key }}[{{ $field }}]" id="{{ $key }}_{{ $field }}" class="form-control" rows="3">{{ $saved[$field] ?? '' }}</textarea>
                                                @else
                                                    <input type="text" name="{{ $key }}[{{ $field }}]" id="{{ $key }}_{{ $field }}" class="form-control" value="{{ $saved[$field] ?? '' }}">
                                                @endif
                                            </div>
                                        @endforeach
                                    @endif
                                    @if ($key === 'bkash')
                                        <div class="form-group">
                                            <label for="bkash_testers">Test accounts (sandbox)</label>
                                            <textarea name="bkash_testers" id="bkash_testers" class="form-control" rows="3"
                                                      placeholder="User id, login or phone, one per line">{{ old('bkash_testers', implode("\n", $saved['testers'] ?? [])) }}</textarea>
                                            @foreach ($bkashTesters as $testerId => $testerLogin)
                                                <p class="help-block">{{ $testerId }} = <b>{{ $testerLogin }}</b></p>
                                            @endforeach
                                            <p class="help-block">Saved as user ids. Not used when the environment is Live.</p>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="form-group">
                            <label for="default_gateway">Default payment method</label>
                            <select name="default_gateway" id="default_gateway" class="form-control">
                                <option value="">First method that is active</option>
                                @foreach($methods as $key => $name)
                                    <option value="{{ $key }}" {{ $defaultGateway === $key ? 'selected' : '' }} {{ in_array($key, $readyMethods, true) ? '' : 'disabled' }}>
                                        {{ $name }}{{ in_array($key, $readyMethods, true) ? '' : ' (not available yet)' }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="help-block">Shown first and already chosen for customers. A method that is not active is never used.</p>
                        </div>
                    </div>
                    <div class="panel-footer">
                        <button type="submit" class="btn btn-action">{{ trans('global.save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @foreach(array_chunk($gateways, 2, true) as $chunk)
        <div class="row">
            @foreach($chunk as $gateway => $active)
                @include('Admin.Billing.Gateways.' . $gateway, [
                    'gateway'   => $gateway,
                    'active'    => $active
                 ])
            @endforeach
        </div>
    @endforeach
@stop

@section('javascript')
    <script>
        var endpoint = '{{ route('payments.config_check', 'gateway') }}';

        $('.config-test').click(function (e) {
            var gateway = e.target.id.replace('_test', '');
            $.ajax({
                method: 'GET',
                data: $('#' + gateway).serialize(),
                url: endpoint.replace('gateway', gateway),
                beforeSend: function () {
                    loader.add('div.content');
                },
                success: function (response) {
                    if (response.status === 1) {
                        toastr.success('Config is valid.');
                    } else {
                        toastr.error('Config is invalid. ' + response.error);
                    }
                },
                complete: function () {
                    loader.remove('div.content');
                },
                error: function (jqXHR, textStatus, errorThrown) {
                }
            });
        });

        $('#plan_group_add').click(function () {
            var plan_group = $('.plan_group'),
                clone = plan_group.last().clone(),
                count = plan_group.length;

            clone.find('input').attr('name', 'plan_ids[' + count + ']');
            clone.find('select').attr('name', 'billing_plans[' + count + ']');
            clone.find('select').selectpicker();
            clone.insertBefore('#plan_group_add');

            $('.plan_group_remove').unbind('click').click(removeAction);
        });

        $('.plan_group_remove').click(removeAction);

        function removeAction() {
            if ($('.plan_group_remove').length === 1)
                return;

            $(this).closest('.form-group').remove();
        }
    </script>
@stop