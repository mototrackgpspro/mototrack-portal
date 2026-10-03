import 'dart:async';
import 'dart:convert';

import 'package:crypto/crypto.dart';
import 'package:socket_io_client/socket_io_client.dart' as io;

import '../../main.dart' hide logger;
import '../source/helpers.dart';
import 'configuration.dart';

double? _doubleOrNull(dynamic v) =>
    v is num ? v.toDouble() : double.tryParse(v?.toString() ?? '');

int? _intOrNull(dynamic v) =>
    v is num ? v.toInt() : int.tryParse(v?.toString() ?? '');

/// One `position` push from the server, e.g.
/// {"id":2,"lat":24.86,"lng":89.36,"speed":26,"course":321,"online":"online","timestamp":1790493116}
class VehicleLiveFix {
  final int deviceId;
  final double lat;
  final double lng;
  final double? speed;
  final double? course;
  final String? status; // online | engine | ack | offline
  final DateTime? fixTime;

  const VehicleLiveFix({
    required this.deviceId,
    required this.lat,
    required this.lng,
    this.speed,
    this.course,
    this.status,
    this.fixTime,
  });

  bool? get ignitionOn => switch (status) {
        'online' || 'engine' => true,
        'ack' => false,
        _ => null,
      };

  static VehicleLiveFix? fromJson(Map<String, dynamic> json) {
    final deviceId = _intOrNull(json['id']);
    final lat = _doubleOrNull(json['lat']);
    final lng = _doubleOrNull(json['lng']);
    if (deviceId == null || lat == null || lng == null) return null;
    if (lat == 0 && lng == 0) return null;
    final timestamp = _intOrNull(json['timestamp']);
    return VehicleLiveFix(
      deviceId: deviceId,
      lat: lat,
      lng: lng,
      speed: _doubleOrNull(json['speed']),
      course: _doubleOrNull(json['course']),
      status: json['online']?.toString(),
      fixTime: (timestamp == null || timestamp == 0)
          ? null
          : DateTime.fromMillisecondsSinceEpoch(timestamp * 1000),
    );
  }
}

abstract class VehicleLiveSocketService {
  Stream<VehicleLiveFix> track(int deviceId);
  void stop(int deviceId);
}

class VehicleLiveSocketServiceImplement extends VehicleLiveSocketService {
  io.Socket? _socket;
  final _controllers = <int, StreamController<VehicleLiveFix>>{};
  final _lastFixTimes = <int, DateTime>{};

  @override
  Stream<VehicleLiveFix> track(int deviceId) {
    final existing = _controllers[deviceId];
    if (existing != null && !existing.isClosed) return existing.stream;

    final controller = StreamController<VehicleLiveFix>.broadcast(
      onCancel: () => stop(deviceId),
    );
    _controllers[deviceId] = controller;
    Helpers.printData('Live socket tracking device id $deviceId');

    // (re)connect if there is no socket yet, or the last attempt had no user id
    _socket ??= _connect();
    return controller.stream;
  }

  @override
  void stop(int deviceId) {
    final controller = _controllers.remove(deviceId);
    if (controller != null && !controller.isClosed) controller.close();
    _lastFixTimes.remove(deviceId);
    if (_controllers.isEmpty) {
      _socket?.off('position');
      _socket?.dispose();
      _socket = null;
    }
  }

  io.Socket? _connect() {
    final userId = _intOrNull(box.read('user_id'));
    if (userId == null) {
      Helpers.printData('Live socket not started: no user_id in storage (log in again)');
      return null;
    }
    final room = md5.convert(utf8.encode('user_$userId')).toString();

    final socket = io.io(
      API.liveSocketUrl,
      io.OptionBuilder()
          .setTransports(['websocket'])
          .setPath(API.liveSocketPath)
          .enableReconnection()
          .disableAutoConnect()
          .enableForceNew()
          .build(),
    );

    // The server forgets rooms on every disconnect, so join on every (re)connect.
    // The server's `join` handler sends no acknowledgement — plain emit.
    socket.onConnect((_) {
      Helpers.printData('Live socket connected, joining $room');
      socket.emit('join', room);
    });
    socket.onConnectError((e) => Helpers.printData('Live socket connect error: $e'));
    socket.onError((e) => Helpers.printData('Live socket error: $e'));
    socket.onDisconnect((reason) => Helpers.printData('Live socket disconnected: $reason'));
    socket.on('position', _onPosition);

    socket.connect();
    return socket;
  }

  void _onPosition(dynamic data) {
    Helpers.printData('Live socket position: $data');
    final items = data is List ? data : [data];
    for (final item in items) {
      try {
        final decoded = item is String ? jsonDecode(item) : item;
        if (decoded is! Map) continue;
        final fix = VehicleLiveFix.fromJson(Map<String, dynamic>.from(decoded));
        if (fix == null) continue;

        final controller = _controllers[fix.deviceId];
        if (controller == null || controller.isClosed) continue;

        final fixTime = fix.fixTime;
        if (fixTime != null) {
          final last = _lastFixTimes[fix.deviceId];
          if (last != null && fixTime.isBefore(last)) continue;
          _lastFixTimes[fix.deviceId] = fixTime;
        }
        controller.add(fix);
      } catch (e) {
        Helpers.printData('Live socket payload parse failed: $e');
      }
    }
  }
}
