<?php

require 'D:/www/mototrack/vendor/autoload.php';

$app = require 'D:/www/mototrack/bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Lang;

$keys = [
    'front.hourly_report',
    'front.monthly_report',
    'front.location_report',
    'front.clock_time',
    'front.device_time',
    'front.near_by',
    'front.map',
    'front.view_in_google_map',
    'front.search_vehicles',
    'front.apply',
    'front.date',
    'front.from_time',
    'front.to_time',
    'front.vehicle',
    'front.report_status',
    'front.duration',
    'front.status',
    'front.no_data',
    'front.latitude',
    'front.longitude',
    'front.speed',
    'front.off',
    'front.on',
    'front.idle',
    'front.total_duration',
    'front.google_maps_link',
];

$has = Lang::has('front');
echo 'front namespace has ANY keys? ' . ($has ? 'YES' : 'NO') . PHP_EOL;

foreach ($keys as $k) {
    $v = trans($k);
    $state = Lang::has($k) ? 'HAS   ' : 'MISS  ';
    echo $state . $k . '  =>  [' . $v . ']' . PHP_EOL;
}
