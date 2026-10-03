// Live vehicle positions over Socket.IO for the MotoTrack map.
//
// pubspec.yaml:
//   dependencies:
//     socket_io_client: ^1.0.2   # 1.x = compatible with the portal's Socket.IO v2 server
//     crypto: ^3.0.3
//
// Usage:
//   final live = LiveSocket(userId: 12, onPosition: (p) => moveMarker(p));
//   live.connect();      // when the map opens
//   live.disconnect();   // when the map closes

import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:socket_io_client/socket_io_client.dart' as IO;

class LivePosition {
  final int deviceId;
  final double lat;
  final double lng;
  final double speed;
  final double course; // heading 0-360
  final String status; // online | offline | ack | engine
  final int timestamp; // unix seconds of the GPS fix

  LivePosition.fromJson(Map<String, dynamic> j)
      : deviceId = _i(j['id']),
        lat = _d(j['lat']),
        lng = _d(j['lng']),
        speed = _d(j['speed']),
        course = _d(j['course']),
        status = (j['online'] ?? 'online').toString(),
        timestamp = _i(j['timestamp']);

  static double _d(dynamic v) =>
      v is num ? v.toDouble() : double.tryParse('${v ?? ''}') ?? 0;
  static int _i(dynamic v) => v is num ? v.toInt() : int.tryParse('${v ?? ''}') ?? 0;
}

class LiveSocket {
  /// Same origin as the web map; Nginx forwards /socket.io to the socket server.
  static const String url = 'https://mototrack24.com';

  final int userId; // logged-in user's id (from the login / get_user_data API)
  final void Function(LivePosition position) onPosition;

  IO.Socket? _socket;
  final Map<int, int> _lastTs = {}; // deviceId -> last fix time (drop out-of-order data)

  LiveSocket({required this.userId, required this.onPosition});

  /// Room the portal publishes to for this user: md5('user_<id>')
  String get _room => md5.convert(utf8.encode('user_$userId')).toString();

  void connect() {
    _socket = IO.io(
      url,
      IO.OptionBuilder()
          .setTransports(['websocket'])
          .setPath('/socket.io')
          .enableReconnection()
          .disableAutoConnect()
          .build(),
    );

    // (re)join the room on every connect, including automatic reconnects
    _socket!.onConnect((_) => _socket!.emit('join', _room));

    _socket!.on('position', (data) {
      final list = data is List ? data : [data]; // one device or a batch
      for (final item in list) {
        if (item is! Map) continue;
        final p = LivePosition.fromJson(Map<String, dynamic>.from(item));

        if (p.lat == 0 && p.lng == 0) continue; // invalid fix
        final last = _lastTs[p.deviceId] ?? 0;
        if (p.timestamp != 0 && p.timestamp < last) continue; // older than what we show
        _lastTs[p.deviceId] = p.timestamp;

        onPosition(p);
      }
    });

    _socket!.connect();
  }

  void disconnect() {
    _socket?.dispose();
    _socket = null;
  }
}
