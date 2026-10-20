@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon devices"></i> SMS command
@stop

@section('body')
{!! Form::open(['id' => 'device_sms_command_form', 'route' => 'device_config.sms_command_send', 'method' => 'POST']) !!}
    {!! Form::hidden('device_id', $device->id) !!}

    <div class="mt-section">
        <div class="mt-section-head">
            <span class="mt-section-icon"><i class="fa fa-commenting-o"></i></span>
            <div>
                <div class="mt-section-title">{{ $device->name }}</div>
                <div class="mt-section-sub">Sent by SMS to SIM {{ $device->sim_number }}</div>
            </div>
        </div>

        <div class="form-group">
            {!! Form::label('command', 'Command:') !!}
            {!! Form::select('command', $options, $command, ['class' => 'form-control', 'id' => 'mt-sms-command']) !!}
        </div>

        <div class="form-group">
            <label>SMS that will be sent:</label>
            <pre id="mt-sms-command-list" style="margin:0;padding:10px 12px;border-radius:8px;background:#f6f7f9;border:1px solid #e4e7ec;font-size:13px;white-space:pre-wrap"></pre>
        </div>

        <div id="mt-sms-command-note" class="alert" style="margin-bottom:14px"></div>
    </div>

    {{-- sending result, shown after "Send" --}}
    <div id="mt-sms-result" class="mt-section" style="display:none">
        <div class="mt-section-head">
            <span class="mt-section-icon" id="mt-sms-result-icon"><i class="fa fa-circle-o-notch fa-spin"></i></span>
            <div>
                <div class="mt-section-title" id="mt-sms-result-title">Sending...</div>
                <div class="mt-section-sub" id="mt-sms-result-sub"></div>
            </div>
        </div>
        <ul id="mt-sms-result-list" class="list-unstyled" style="margin:0 0 12px"></ul>
    </div>
{!! Form::close() !!}

<script>
    (function () {
        var map = {!! json_encode($map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
        var $select = $('#mt-sms-command');

        function show() {
            var item = map[$select.val()] || {commands: [], note: ''};
            $('#mt-sms-command-list').text(item.commands.join('\n'));
            $('#mt-sms-command-note')
                .text(item.note || '')
                .toggle(!!item.note)
                .toggleClass('alert-danger', !!item.danger)
                .toggleClass('alert-info', !item.danger);
        }

        $select.on('change', show);
        show();

        /* ---------- send + live result ---------- */
        var $form   = $('#device_sms_command_form');
        var $modal  = $form.closest('.modal');
        var statusUrl = '{{ route('device_config.sms_command_status', ['log_id' => '__ID__']) }}';
        var timer = null, started = 0;

        var STATES = {
            queued:  {title: 'Waiting to send...',  sub: 'The SMS is in the send queue.', icon: 'fa-circle-o-notch fa-spin', color: '#7b8494'},
            sending: {title: 'Sending SMS...',      sub: 'One SMS every few seconds.',   icon: 'fa-circle-o-notch fa-spin', color: '#ec9606'},
            sent:    {title: 'SMS sent',            sub: '',                              icon: 'fa-check',                  color: '#16a34a'},
            partial: {title: 'Some SMS failed',     sub: '',                              icon: 'fa-exclamation-triangle',   color: '#ec9606'},
            failed:  {title: 'SMS not sent',        sub: '',                              icon: 'fa-times',                  color: '#e11d2e'}
        };

        function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }

        function render(state, commands, results, error, sentAt) {
            var st = STATES[state] || STATES.queued;
            var done = state === 'sent' || state === 'partial' || state === 'failed';

            $('#mt-sms-result').show();
            $('#mt-sms-result-icon').html('<i class="fa ' + st.icon + '"></i>').css({color: st.color, background: st.color + '1a'});
            $('#mt-sms-result-title').text(st.title).css('color', st.color);
            $('#mt-sms-result-sub').text(done ? (sentAt ? 'Finished at ' + sentAt : '') + (error ? (sentAt ? ' - ' : '') + error : '') : st.sub);

            var html = '';
            $.each(commands || [], function (i, cmd) {
                var r = (results || [])[i];
                var icon, color, extra = '';
                if (r && r.ok)      { icon = 'fa-check-circle';  color = '#16a34a'; }
                else if (r)         { icon = 'fa-times-circle';  color = '#e11d2e'; extra = r.error ? ' <small style="color:#e11d2e">' + esc(r.error) + '</small>' : ''; }
                else if (done)      { icon = 'fa-minus-circle';  color = '#7b8494'; }
                else                { icon = 'fa-clock-o';       color = '#7b8494'; }
                html += '<li style="padding:6px 0;border-bottom:1px solid #f0f1f4">'
                      + '<i class="fa ' + icon + '" style="color:' + color + ';width:18px"></i> '
                      + '<code style="background:none;color:#1f2633">' + esc(cmd) + '</code>' + extra + '</li>';
            });
            $('#mt-sms-result-list').html(html);

            if (done) {
                stop();
                $('.mt-sms-send').prop('disabled', false).text('Send again');
            }
        }

        function stop() { if (timer) { clearTimeout(timer); timer = null; } }

        function poll(id) {
            $.getJSON(statusUrl.replace('__ID__', id))
                .done(function (r) {
                    render(r.state, r.commands, r.results, r.error, r.sent_at);
                    if (timer === null && ['sent', 'partial', 'failed'].indexOf(r.state) !== -1) return;
                    if (Date.now() - started > 180000) {
                        stop();
                        $('#mt-sms-result-sub').text('Still waiting after 3 minutes. The send queue worker may not be running - check Activation history later.');
                        $('.mt-sms-send').prop('disabled', false).text('Send again');
                        return;
                    }
                    timer = setTimeout(function () { poll(id); }, 2000);
                })
                .fail(function () {
                    timer = setTimeout(function () { poll(id); }, 4000);
                });
        }

        function firstError(r) {
            if (!r) return null;
            if (r.errors) {
                for (var k in r.errors) {
                    var v = r.errors[k];
                    return $.isArray(v) ? v[0] : v;
                }
            }
            return r.message || r.error || null;
        }

        function showError(msg) {
            render('failed', [], [], msg || 'The command could not be sent.', null);
        }

        $(document).off('click.mtSms').on('click.mtSms', '.mt-sms-send', function () {
            stop();
            $('.mt-sms-send').prop('disabled', true).text('Sending...');
            var item = map[$select.val()] || {commands: []};
            render('queued', item.commands, [], null, null);

            $.ajax({type: 'POST', url: $form.attr('action'), data: $form.serialize(), dataType: 'json'})
                .done(function (r) {
                    if (r && r.log_id) {
                        started = Date.now();
                        timer = 0;
                        poll(r.log_id);
                    } else if (r && r.status == 2) {
                        render('queued', item.commands, [], null, null);
                        $('#mt-sms-result-sub').text('Queued. See Activation history for the result.');
                        $('.mt-sms-send').prop('disabled', false).text('Send again');
                    } else {
                        showError(firstError(r));
                        $('.mt-sms-send').prop('disabled', false).text('Send');
                    }
                })
                .fail(function (xhr) {
                    showError(firstError(xhr.responseJSON));
                    $('.mt-sms-send').prop('disabled', false).text('Send');
                });
        });

        $select.on('change', function () {
            if (timer === null) { $('#mt-sms-result').hide(); $('.mt-sms-send').text('Send'); }
        });
        $modal.on('hidden.bs.modal', stop);
    })();
</script>
@stop

@section('buttons')
    <button type="button" class="btn btn-action mt-sms-send">Send</button>
    <button type="button" class="btn btn-default" data-dismiss="modal">{!! trans('global.cancel') !!}</button>
@stop
