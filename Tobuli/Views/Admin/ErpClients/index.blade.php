@extends('Admin.Layouts.default')

@section('styles')
<style>
    #erpc{color:#1f2937;padding-bottom:24px}
    #erpc .erpc-box{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px 18px;margin-bottom:16px}
    #erpc h3{margin:0 0 12px;font-size:16px;font-weight:600}
    #erpc .erpc-new{background:#ecfdf3;border-color:#86efac}
    #erpc .erpc-new code{display:inline-block;background:#fff;border:1px solid #d1d5db;border-radius:4px;padding:2px 8px;font-size:13px;word-break:break-all}
    #erpc .erpc-new dt{width:150px;float:left;font-weight:600;clear:left;margin-bottom:6px}
    #erpc .erpc-new dd{margin:0 0 6px 160px}
    #erpc .erpc-grid{display:grid;grid-template-columns:1.2fr 2fr 1.4fr .6fr auto;gap:10px;align-items:end}
    #erpc label{font-size:12px;color:#6b7280;margin-bottom:3px;display:block;font-weight:500}
    #erpc table{width:100%;border-collapse:collapse;font-size:13px}
    #erpc th{background:#fdecee;text-align:left;padding:8px 10px;font-size:12px;text-transform:uppercase;letter-spacing:.03em}
    #erpc td{padding:9px 10px;border-top:1px solid #eef0f3;vertical-align:top}
    #erpc .erpc-muted{color:#6b7280;font-size:12px}
    #erpc .erpc-actions form{display:inline}
    #erpc .erpc-actions .btn{margin:0 4px 4px 0}
    #erpc .erpc-badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:12px}
    #erpc .erpc-on{background:#dcfce7;color:#15803d}
    #erpc .erpc-off{background:#fee2e2;color:#b91c1c}
    #erpc .erpc-hook{display:flex;gap:6px;margin-top:6px;flex-wrap:wrap}
    #erpc .erpc-hook input[type=text]{min-width:230px}
    #erpc .erpc-api{font-size:13px}
    #erpc .erpc-api code{background:#f3f4f6;border-radius:4px;padding:1px 6px}
    @media (max-width:991px){#erpc .erpc-grid{grid-template-columns:1fr 1fr}#erpc .erpc-new dt{float:none;width:auto}#erpc .erpc-new dd{margin-left:0}}
</style>
@stop

@section('content')
<div id="erpc">

    @if (session('erp_new'))
        @php $n = session('erp_new'); @endphp
        <div class="erpc-box erpc-new">
            <h3><i class="fa fa-check-circle"></i> {{ $n['title'] }}: {{ $n['name'] }}</h3>
            <p><b>Copy these now. The secret is shown only this once.</b></p>
            <dl>
                <dt>API base URL</dt>      <dd><code>{{ $baseUrl }}</code></dd>
                <dt>client_id</dt>         <dd><code>{{ $n['client_id'] }}</code></dd>
                <dt>client_secret</dt>     <dd><code>{{ $n['client_secret'] }}</code></dd>
                @if (!empty($n['webhook_secret']))
                    <dt>webhook secret</dt><dd><code>{{ $n['webhook_secret'] }}</code> <span class="erpc-muted">(signs every alert: header X-Signature)</span></dd>
                @endif
            </dl>
            <button type="button" class="btn btn-default btn-sm" id="erpc-copy"><i class="fa fa-clipboard"></i> Copy all</button>
            <textarea id="erpc-copytext" style="position:absolute;left:-9999px">API base URL: {{ $baseUrl }}
client_id: {{ $n['client_id'] }}
client_secret: {{ $n['client_secret'] }}@if (!empty($n['webhook_secret']))

webhook secret: {{ $n['webhook_secret'] }}@endif</textarea>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $e) <div>{{ $e }}</div> @endforeach</div>
    @endif

    <div class="erpc-box">
        <h3><i class="fa fa-plug"></i> New API client</h3>
        <form method="POST" action="{{ route('admin.erp_clients.store') }}">
            {{ csrf_field() }}
            <div class="erpc-grid">
                <div>
                    <label>Name</label>
                    <input type="text" name="name" class="form-control" placeholder="Turbomill ERP" value="{{ old('name') }}" required maxlength="100">
                </div>
                <div>
                    <label>Account (the ERP sees only this account's devices)</label>
                    <select name="user_id" class="form-control" required>
                        <option value="">Choose account...</option>
                        @foreach ($accounts as $a)
                            <option value="{{ $a['id'] }}" {{ old('user_id') == $a['id'] ? 'selected' : '' }}>{{ $a['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Alert webhook URL (optional, https)</label>
                    <input type="text" name="webhook" class="form-control" placeholder="https://erp.example.com/gps/alerts" value="{{ old('webhook') }}">
                </div>
                <div>
                    <label>Calls / minute</label>
                    <input type="number" name="rate" class="form-control" value="{{ old('rate', 120) }}" min="10" max="2000">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Create</button>
                </div>
            </div>
        </form>
    </div>

    <div class="erpc-box">
        <h3>API clients</h3>
        <div style="overflow:auto">
        <table>
            <thead>
                <tr><th>Name</th><th>client_id</th><th>Account</th><th>Alert webhook</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
            @forelse ($clients as $c)
                @php
                    $u = $c->user;
                    $uname = $u && $u->client ? trim(($u->client->first_name ?? '') . ' ' . ($u->client->last_name ?? '')) : '';
                @endphp
                <tr>
                    <td><b>{{ $c->name }}</b><div class="erpc-muted">{{ $c->created_at }}</div></td>
                    <td><code>{{ $c->client_id }}</code><div class="erpc-muted">{{ $c->rate_limit_per_min }} calls / min</div></td>
                    <td>
                        @if ($u)
                            {{ $uname !== '' ? $uname : ($u->email ?: $u->phone_number) }}
                            <div class="erpc-muted">{{ $deviceCounts[$c->id] ?? 0 }} devices</div>
                        @else
                            <span class="erpc-muted">account deleted</span>
                        @endif
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.erp_clients.webhook', $c->id) }}">
                            {{ csrf_field() }}
                            <div class="erpc-hook">
                                <input type="text" name="webhook" class="form-control input-sm" value="{{ $c->webhook_url }}" placeholder="https://... (empty = no alerts)">
                                <input type="number" name="rate" class="form-control input-sm" style="width:80px" value="{{ $c->rate_limit_per_min }}" min="10" max="2000" title="calls per minute">
                                <button class="btn btn-default btn-sm" type="submit">Save</button>
                            </div>
                        </form>
                        @if ($c->webhook_secret)
                            <div class="erpc-muted" style="margin-top:4px">
                                <a href="javascript:" onclick="$(this).next().toggle();return false;">show webhook secret</a>
                                <code style="display:none">{{ $c->webhook_secret }}</code>
                            </div>
                        @endif
                    </td>
                    <td><span class="erpc-badge {{ $c->active ? 'erpc-on' : 'erpc-off' }}">{{ $c->active ? 'Active' : 'Disabled' }}</span></td>
                    <td class="erpc-actions">
                        <form method="POST" action="{{ route('admin.erp_clients.secret', $c->id) }}" onsubmit="return confirm('Create a new secret? The old secret and all tokens stop working.');">
                            {{ csrf_field() }}<button class="btn btn-default btn-sm" type="submit"><i class="fa fa-key"></i> New secret</button>
                        </form>
                        <form method="POST" action="{{ route('admin.erp_clients.toggle', $c->id) }}">
                            {{ csrf_field() }}<button class="btn btn-default btn-sm" type="submit">{{ $c->active ? 'Disable' : 'Enable' }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.erp_clients.delete', $c->id) }}" onsubmit="return confirm('Delete this API client?');">
                            {{ csrf_field() }}<button class="btn btn-danger btn-sm" type="submit"><i class="fa fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="erpc-muted" style="text-align:center;padding:18px">No API clients yet. Create the first one above.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="erpc-box erpc-api">
        <h3>How the ERP connects</h3>
        <p>Base URL: <code>{{ $baseUrl }}</code>. All times are UTC (ISO 8601).</p>
        <ol>
            <li>Login: <code>POST /auth/token</code> with <code>{"client_id": "...", "client_secret": "..."}</code> gives an access token (4 hours) and a refresh token.</li>
            <li>Every call sends <code>Authorization: Bearer &lt;access_token&gt;</code>. Refresh with <code>POST /auth/refresh</code>.</li>
            <li>Calls: <code>GET /devices</code>, <code>GET /locations</code>, <code>GET /track</code>, <code>GET /parking</code>, <code>PUT /devices/{imei}</code>, <code>GET /mileage</code>.</li>
        </ol>
    </div>
</div>
@stop

@section('javascript')
<script>
    (function () {
        var b = document.getElementById('erpc-copy');
        if (!b) return;
        b.addEventListener('click', function () {
            var t = document.getElementById('erpc-copytext');
            t.select();
            try { document.execCommand('copy'); b.innerHTML = '<i class="fa fa-check"></i> Copied'; } catch (e) {}
        });
    })();
</script>
@stop
