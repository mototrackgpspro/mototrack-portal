<div class="row dash-stat-row">
    @foreach($statuses as $status)
        <div class="col-xs-6 col-sm-4 col-md-2">
            <a class="stat-box" style="--c: {{ $status['color'] }}" href="{{ $status['url'] }}" target="_blank">
                <div class="title"><span class="dash-dot"></span>{{ $status['label'] }}</div>
                <div class="count" data-key="{{ $status['label'] }}">{{ $status['data'] }}</div>
                <div class="link">{{ trans('global.view_details') }}</div>
            </a>
        </div>
    @endforeach
</div>

<div class="row">
    @if(Auth::user()->perm('events', 'view'))
        <div class="col-sm-6">
            @include("Frontend.Dashboard.Blocks.device_overview.events")
        </div>
    @endif

    <div class="col-sm-6">
        @include("Frontend.Dashboard.Blocks.device_overview.graph")
    </div>
</div>

<script type='text/javascript'>
    // Visual only: entrance animation on first render, count-up / bump when a number changes on refresh.
    (function () {
        var prev = window._dash_overview_counts || null,
            store = {},
            $row = $('#block_device_overview .dash-stat-row');

        if (!prev) {
            $row.addClass('dash-animate');
        }

        $row.find('.count').each(function () {
            var $el = $(this),
                key = $el.data('key'),
                text = $.trim($el.text()),
                target = parseFloat(text);

            store[key] = text;

            if (isNaN(target) || String(target) !== text) return;

            var from = prev ? parseFloat(prev[key]) : 0;
            if (isNaN(from)) from = 0;
            if (from === target) return;

            if (prev) {
                $el.removeClass('dash-bump');
                void this.offsetWidth;
                $el.addClass('dash-bump');
            }

            var start = null, duration = prev ? 500 : 900;
            function step(ts) {
                if (!start) start = ts;
                var p = Math.min((ts - start) / duration, 1),
                    eased = 1 - Math.pow(1 - p, 3);
                $el.text(Math.round(from + (target - from) * eased));
                if (p < 1) window.requestAnimationFrame(step);
                else $el.text(text);
            }
            if (window.requestAnimationFrame) window.requestAnimationFrame(step);
        });

        window._dash_overview_counts = store;
    })();

    if ( typeof _static_device_overview === "undefined") {
        var _static_device_overview = true;
    }

    if (_static_device_overview && $('#dashboard').is(':visible')) {
        _static_device_overview = false;
        setTimeout(function () {
            _static_device_overview = true;
            app.dashboard.loadBlockContent('device_overview', true);
        }, 10000);
    }
</script>
