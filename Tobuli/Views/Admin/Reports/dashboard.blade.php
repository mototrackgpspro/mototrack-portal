@extends('admin::Layouts.default')

@section('styles')
    <style>
        #dashboard_overview .dash-cards{
            display:flex; gap:15px; flex-wrap:wrap; margin-bottom:20px;
        }
        #dashboard_overview .dash-card{
            flex:1; min-width:150px; padding:18px 20px; border-radius:8px;
            color:#fff; text-align:center; box-shadow:0 2px 8px rgba(0,0,0,.12);
        }
        #dashboard_overview .dash-card .card-label{
            font-size:11px; text-transform:uppercase; letter-spacing:1px; opacity:.9; margin-bottom:6px;
        }
        #dashboard_overview .dash-card .card-value{ font-size:28px; font-weight:700; }
        #dashboard_overview .dash-card .card-sub{ font-size:11px; opacity:.8; margin-top:4px; }
        #dashboard_overview .card-total{ background:linear-gradient(135deg,#3498db,#2980b9); }
        #dashboard_overview .card-active{ background:linear-gradient(135deg,#27ae60,#219a52); }
        #dashboard_overview .card-inactive{ background:linear-gradient(135deg,#95a5a6,#7f8c8d); }
        #dashboard_overview .card-expired{ background:linear-gradient(135deg,#e74c3c,#c0392b); }
        #dashboard_overview .card-expiring{ background:linear-gradient(135deg,#f39c12,#e67e22); }
        #dashboard_overview .card-online{ background:linear-gradient(135deg,#2ecc71,#27ae60); }
        #dashboard_overview .card-offline{ background:linear-gradient(135deg,#e74c3c,#c0392b); }

        #dashboard_overview .dash-panel{
            background:#fff; border:1px solid #e8ecf1; border-radius:8px;
            padding:20px; margin-bottom:20px; box-shadow:0 1px 4px rgba(0,0,0,.06);
        }
        #dashboard_overview .dash-panel h4{
            font-size:14px; font-weight:700; color:#23324a; margin:0 0 12px;
            padding-bottom:8px; border-bottom:1px solid #eee;
        }
        #dashboard_overview .dash-table{
            width:100%; border-collapse:collapse; font-size:12px;
        }
        #dashboard_overview .dash-table th{
            background:#f7f9fc; padding:8px 10px; text-align:left;
            font-weight:600; color:#555; border-bottom:2px solid #eee;
        }
        #dashboard_overview .dash-table td{
            padding:7px 10px; border-bottom:1px solid #f0f0f0; color:#333;
        }
        #dashboard_overview .dash-table tr:hover td{ background:#f8fafd; }
        #dashboard_overview .status-badge{
            display:inline-block; padding:2px 8px; border-radius:3px;
            font-size:10px; font-weight:700; color:#fff; text-transform:uppercase;
        }
        #dashboard_overview .badge-online{ background:#27ae60; }
        #dashboard_overview .badge-offline{ background:#95a5a6; }
        #dashboard_overview .badge-ack{ background:#f39c12; }
        #dashboard_overview .badge-engine{ background:#3498db; }
        #dashboard_overview .chart-container{ position:relative; height:250px; }
        #dashboard_overview .word-break{ word-break:break-word; white-space:normal; }
    </style>
@stop

@section('content')
    <div id="dashboard_overview">

        <div class="dash-cards">
            <div class="dash-card card-total">
                <div class="card-label">Total Vehicles</div>
                <div class="card-value">{{ $total }}</div>
            </div>
            <div class="dash-card card-active">
                <div class="card-label">Activated</div>
                <div class="card-value">{{ $activated }}</div>
            </div>
            <div class="dash-card card-inactive">
                <div class="card-label">Inactivated</div>
                <div class="card-value">{{ $inactivated }}</div>
            </div>
            <div class="dash-card card-expired">
                <div class="card-label">Expired</div>
                <div class="card-value">{{ $expired }}</div>
            </div>
            <div class="dash-card card-expiring">
                <div class="card-label">Expiring Soon</div>
                <div class="card-value">{{ $expiringSoon }}</div>
                <div class="card-sub">within 30 days</div>
            </div>
            <div class="dash-card card-online">
                <div class="card-label">Online</div>
                <div class="card-value">{{ $online }}</div>
            </div>
            <div class="dash-card card-offline">
                <div class="card-label">Offline</div>
                <div class="card-value">{{ $offline }}</div>
            </div>
        </div>

        <div class="dash-panel">
            <h4><i class="fa fa-line-chart"></i> Distance Overview ({{ \Carbon\Carbon::now()->format('M Y') }})</h4>
            <div class="chart-container">
                <canvas id="distanceChart"></canvas>
            </div>
        </div>

        <div style="display:flex; gap:20px; flex-wrap:wrap;">
            <div class="dash-panel" style="flex:1; min-width:400px;">
                <h4><i class="fa fa-map-pin"></i> Last Locations</h4>
                <div style="overflow-x:auto;">
                    <table class="dash-table">
                        <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Plate</th>
                            <th>Status</th>
                            <th>Last Time</th>
                            <th>Nearby</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($lastLocations as $loc)
                            @php
                                $badgeClass = 'badge-offline';
                                if ($loc['status'] === 'online') $badgeClass = 'badge-online';
                                elseif ($loc['status'] === 'ack') $badgeClass = 'badge-ack';
                                elseif ($loc['status'] === 'engine') $badgeClass = 'badge-engine';
                            @endphp
                            <tr>
                                <td>{{ $loc['device'] }}</td>
                                <td>{{ $loc['plate'] }}</td>
                                <td><span class="status-badge {{ $badgeClass }}">{{ $loc['status'] }}</span></td>
                                <td>{{ $loc['last_time'] }}</td>
                                <td class="word-break">{{ $loc['nearby'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" style="text-align:center; color:#999;">No data</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="dash-panel" style="flex:1; min-width:400px;">
                <h4><i class="fa fa-clock-o"></i> Recent Activity</h4>
                <div style="overflow-x:auto;">
                    <table class="dash-table">
                        <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Plate</th>
                            <th>Last Seen</th>
                            <th>Speed</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse($recentPositions as $pos)
                            <tr>
                                <td>{{ $pos['device'] }}</td>
                                <td>{{ $pos['plate'] }}</td>
                                <td>{{ $pos['last_time'] }}</td>
                                <td>{{ round($pos['speed'], 1) }} km/h</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="text-align:center; color:#999;">No data</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
@stop

@section('javascript')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
    <script>
        var ctx = document.getElementById('distanceChart');
        if (ctx) {
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: {!! json_encode($chartLabels) !!},
                    datasets: [{
                        label: 'Distance (KM)',
                        data: {!! json_encode($chartData) !!},
                        backgroundColor: 'rgba(47,123,209,0.7)',
                        borderColor: 'rgba(47,123,209,1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, ticks: { font: { size: 11 } } },
                        x: { ticks: { font: { size: 10 } } }
                    }
                }
            });
        }
    </script>
@stop
