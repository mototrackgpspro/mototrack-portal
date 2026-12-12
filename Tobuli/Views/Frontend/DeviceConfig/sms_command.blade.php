@extends('Frontend.Layouts.modal')

@section('title')
    <i class="icon devices"></i> Device command
@stop

@section('body')
{!! Form::open(['id' => 'device_sms_command_form', 'route' => 'device_config.sms_command_send', 'method' => 'POST']) !!}
    {!! Form::hidden('device_id', $device->id) !!}

    <div class="mt-section">
        <div class="mt-section-head">
            <span class="mt-section-icon"><i class="fa fa-commenting-o"></i></span>
            <div>
                <div class="mt-section-title">
                    {{ $device->name }}
                    @if(!empty($isOnline))
                        <span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#dcfce7;color:#15803d;vertical-align:middle">Online</span>
                    @else
                        <span style="display:inline-block;margin-left:6px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#f3f4f6;color:#6b7280;vertical-align:middle">Offline</span>
                    @endif
                </div>
                <div class="mt-section-sub" id="mt-cmd-sub">
                    @if(($defaultChannel ?? 'gprs') === 'gprs')
                        Sent via GPRS (Free) — tracker reply will appear below
                    @else
                        Sent by SMS to SIM {{ $device->sim_number }}
                    @endif
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>Send via:</label>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <label style="flex:1;min-width:170px;margin:0;padding:8px 12px;border:1px solid #d0d5dd;border-radius:8px;cursor:pointer;display:flex;align-items:center;gap:8px;background:#fff;font-weight:500" id="mt-ch-gprs-box">
                    <input type="radio" name="channel" value="gprs" {{ ($defaultChannel ?? 'gprs') === 'gprs' ? 'checked' : '' }} {{ empty($isOnline) ? 'disabled' : '' }}>
                    <span>
                        <strong style="color:#15803d">GPRS (Free)</strong>
                        <small style="display:block;color:#667085;font-weight:400">
                            {{ !empty($isOnline) ? 'Instant, shows tracker reply' : 'Device is offline' }}
                        </small>
                    </span>
                </label>
                <label style="flex:1;min-width:170px;margin:0;padding:8px 12px;border:1px solid #d0d5dd;border-radius:8px;cursor:pointer;display:flex;align-items:center;gap:8px;background:#fff;font-weight:500" id="mt-ch-sms-box">
                    <input type="radio" name="channel" value="sms" {{ ($defaultChannel ?? 'gprs') === 'sms' ? 'checked' : '' }} {{ empty($hasSim) ? 'disabled' : '' }}>
                    <span>
                        <strong>SMS</strong>
                        <small style="display:block;color:#667085;font-weight:400">
                            {{ !empty($hasSim) ? 'SIM ' . $device->sim_number . ' (uses balance)' : 'No SIM number set' }}
                        </small>
                    </span>
                </label>
            </div>
        </div>

        <div class="form-group">
            {!! Form::label('command', 'Command:') !!}
            {!! Form::select('command', $options, $command, ['class' => 'form-control', 'id' => 'mt-sms-command']) !!}
        </div>

        <div class="form-group">
            <label id="mt-cmd-list-label">Command that will be sent:</label>
            <pre id="mt-sms-command-list" style="margin:0;padding:10px 12px;border-radius:8px;background:#f6f7f9;border:1px solid #e4e7ec;font-size:13px;white-space:pre-wrap"></pre>
        </div>

        <div id="mt-sms-command-note" class="alert" style="margin-bottom:14px"></div>
    </div>

    {{-- sending result + tracker response, shown after "Send" --}}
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
        var simNumber = {!! json_encode((string) $device->sim_number) !!};
        var $select = $('#mt-sms-command');
        var $form   = $('#device_sms_command_form');
        var $modal  = $form.closest('.modal');
        var statusUrl = '{{ route('device_config.sms_command_status', ['log_id' => '__ID__']) }}';
        var timer = null, started = 0;

        function currentChannel() {
            return $form.find('input[name="channel"]:checked').val() || 'gprs';
        }

        function updateChannelUi() {
            var ch = currentChannel();
            $('#mt-ch-gprs-box').css({
                borderColor: ch === 'gprs' ? '#16a34a' : '#d0d5dd',
                background:  ch === 'gprs' ? '#f0fdf4' : '#fff'
            });
            $('#mt-ch-sms-box').css({
                borderColor: ch === 'sms' ? '#2563eb' : '#d0d5dd',
                background:  ch === 'sms' ? '#eff6ff' : '#fff'
            });
            $('#mt-cmd-sub').text(
                ch === 'gprs'
                    ? 'Sent via GPRS (Free) — tracker reply will appear below'
                    : 'Sent by SMS to SIM ' + simNumber
            );
            $('#mt-cmd-list-label').text(
                ch === 'gprs' ? 'GPRS command that will be sent (Free):' : 'SMS that will be sent:'
            );
        }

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
        $form.find('input[name="channel"]').on('change', updateChannelUi);
        updateChannelUi();
        show();

        function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }

        function render(state, commands, results, error, sentAt, channel, waitingReplies) {
            var isGprs = channel === 'gprs';
            var done = (state === 'sent' || state === 'partial' || state === 'failed') && !waitingReplies;

            var title, sub, icon, color;
            if (state === 'queued' || state === 'sending') {
                title = isGprs ? 'Sending via GPRS...' : (state === 'queued' ? 'Waiting to send...' : 'Sending SMS...');
                sub   = isGprs ? 'Sending command to tracker.' : (state === 'queued' ? 'The SMS is in the send queue.' : 'One SMS every few seconds.');
                icon  = 'fa-circle-o-notch fa-spin';
                color = '#ec9606';
            } else if (waitingReplies) {
                title = 'Sent via GPRS — waiting for reply...';
                sub   = 'Listening for tracker response text.';
                icon  = 'fa-circle-o-notch fa-spin';
                color = '#2563eb';
            } else if (state === 'sent') {
                title = isGprs ? 'GPRS command sent' : 'SMS sent';
                sub   = sentAt ? 'Finished at ' + sentAt : '';
                icon  = 'fa-check';
                color = '#16a34a';
            } else if (state === 'partial') {
                title = isGprs ? 'Some GPRS commands failed' : 'Some SMS failed';
                sub   = (sentAt ? 'Finished at ' + sentAt : '') + (error ? (sentAt ? ' - ' : '') + error : '');
                icon  = 'fa-exclamation-triangle';
                color = '#ec9606';
            } else {
                title = isGprs ? 'GPRS command failed' : 'SMS not sent';
                sub   = (sentAt ? 'Finished at ' + sentAt : '') + (error ? (sentAt ? ' - ' : '') + error : '');
                icon  = 'fa-times';
                color = '#e11d2e';
            }

            $('#mt-sms-result').show();
            $('#mt-sms-result-icon').html('<i class="fa ' + icon + '"></i>').css({color: color, background: color + '1a'});
            $('#mt-sms-result-title').text(title).css('color', color);
            $('#mt-sms-result-sub').text(sub);

            var html = '';
            $.each(commands || [], function (i, cmd) {
                var r = (results || [])[i];
                var rIcon, rColor, extra = '', replyHtml = '';
                if (r && r.ok) {
                    rIcon = 'fa-check-circle';
                    rColor = '#16a34a';
                    if (isGprs) {
                        if (r.reply) {
                            replyHtml = '<div style="margin:6px 0 2px 22px;padding:8px 10px;border-radius:6px;background:#f0fdf4;border:1px solid #bbf7d0;color:#14532d;font-family:monospace;font-size:12px;white-space:pre-wrap;word-break:break-word">'
                                + '<strong>Reply:</strong> ' + esc(r.reply)
                                + (r.reply_at ? '<div style="margin-top:2px;font-family:sans-serif;font-size:11px;color:#4b5563">' + esc(r.reply_at) + '</div>' : '')
                                + '</div>';
                        } else if (waitingReplies) {
                            replyHtml = '<div style="margin:4px 0 2px 22px;font-size:12px;color:#2563eb"><i class="fa fa-circle-o-notch fa-spin"></i> Waiting for tracker reply...</div>';
                        } else {
                            replyHtml = '<div style="margin:4px 0 2px 22px;font-size:12px;color:#6b7280">Sent via GPRS (no text reply returned by tracker).</div>';
                        }
                    }
                } else if (r) {
                    rIcon = 'fa-times-circle';
                    rColor = '#e11d2e';
                    extra = r.error ? ' <small style="color:#e11d2e">' + esc(r.error) + '</small>' : '';
                } else if (done) {
                    rIcon = 'fa-minus-circle';
                    rColor = '#7b8494';
                } else {
                    rIcon = 'fa-clock-o';
                    rColor = '#7b8494';
                }
                html += '<li style="padding:6px 0;border-bottom:1px solid #f0f1f4">'
                      + '<i class="fa ' + rIcon + '" style="color:' + rColor + ';width:18px"></i> '
                      + '<code style="background:none;color:#1f2633">' + esc(cmd) + '</code>' + extra
                      + replyHtml + '</li>';
            });
            $('#mt-sms-result-list').html(html);

            if (done) {
                stop();
                $('.mt-sms-send').prop('disabled', false).text('Send again');
            }
        }

        function stop() { if (timer) { clearTimeout(timer); timer = null; } }

        function poll(id, ch) {
            $.getJSON(statusUrl.replace('__ID__', id))
                .done(function (r) {
                    var channel = r.channel || ch || 'sms';
                    var waiting = !!r.waiting_replies;
                    render(r.state, r.commands, r.results, r.error, r.sent_at, channel, waiting);

                    var terminal = ['sent', 'partial', 'failed'].indexOf(r.state) !== -1;
                    if (terminal && !waiting) {
                        stop();
                        return;
                    }
                    if (Date.now() - started > 180000) {
                        stop();
                        $('#mt-sms-result-sub').text('Timed out waiting for response.');
                        $('.mt-sms-send').prop('disabled', false).text('Send again');
                        return;
                    }
                    timer = setTimeout(function () { poll(id, channel); }, channel === 'gprs' ? 1500 : 2000);
                })
                .fail(function () {
                    timer = setTimeout(function () { poll(id, ch); }, 3000);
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
            render('failed', [], [], msg || 'The command could not be sent.', null, currentChannel(), false);
        }

        $(document).off('click.mtSms').on('click.mtSms', '.mt-sms-send', function () {
            stop();
            var ch = currentChannel();
            $('.mt-sms-send').prop('disabled', true).text('Sending...');
            var item = map[$select.val()] || {commands: []};
            render('sending', item.commands, [], null, null, ch, false);

            $.ajax({type: 'POST', url: $form.attr('action'), data: $form.serialize(), dataType: 'json'})
                .done(function (r) {
                    if (r && r.log_id) {
                        started = Date.now();
                        timer = 0;
                        poll(r.log_id, r.channel || ch);
                    } else if (r && r.status == 2) {
                        render('queued', item.commands, [], null, null, ch, false);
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
