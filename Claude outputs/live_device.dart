// One vehicle as returned by get_devices / get_devices_latest
// (fields from App\Transformers\ApiV1\DeviceFullTransformer on the portal).

class LiveDevice {
  final int id;
  final String name;
  final String status; // online | offline | ack | engine | blocked
  final double lat;
  final double lng;
  final double speed;
  final double course; // 0-360, heading
  final int timestamp; // unix seconds of the GPS fix
  final String time; // human readable time
  final String iconColor; // status colour name from the portal (green, red, yellow...)
  final String stopDuration;

  const LiveDevice({
    required this.id,
    required this.name,
    required this.status,
    required this.lat,
    required this.lng,
    required this.speed,
    required this.course,
    required this.timestamp,
    required this.time,
    required this.iconColor,
    required this.stopDuration,
  });

  bool get hasValidPosition => !(lat == 0 && lng == 0);
  bool get isMoving => speed > 0 && status != 'offline';

  // The API mixes numbers and strings ("-") so parse defensively.
  static double _d(dynamic v) {
    if (v == null) return 0;
    if (v is num) return v.toDouble();
    return double.tryParse(v.toString()) ?? 0;
  }

  static int _i(dynamic v) {
    if (v == null) return 0;
    if (v is num) return v.toInt();
    return int.tryParse(v.toString()) ?? 0;
  }

  factory LiveDevice.fromJson(Map<String, dynamic> j) => LiveDevice(
        id: _i(j['id']),
        name: (j['name'] ?? '').toString(),
        status: (j['online'] ?? 'offline').toString(),
        lat: _d(j['lat']),
        lng: _d(j['lng']),
        speed: _d(j['speed']),
        course: _d(j['course']),
        timestamp: _i(j['timestamp']),
        time: (j['time'] ?? '').toString(),
        iconColor: (j['icon_color'] ?? '').toString(),
        stopDuration: (j['stop_duration'] ?? '').toString(),
      );
}

/// Result of one get_devices_latest call.
class LatestResult {
  final List<LiveDevice> items; // only devices that changed since `time`
  final List<Map<String, dynamic>> events; // new alerts
  final int time; // pass this back on the next call

  LatestResult(this.items, this.events, this.time);
}
