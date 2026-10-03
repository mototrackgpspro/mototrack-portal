import 'dart:async';

import 'package:flutter/widgets.dart';

import '../models/live_device.dart';
import 'mototrack_api.dart';

/// Polls get_devices_latest and pushes changed vehicles to [onDevices].
///
/// Server-friendly by design:
///  * polls only while started (call start() when the map is visible)
///  * pauses automatically when the app goes to background
///  * slows down (5s -> 15s -> 30s) while nothing is moving
///  * never runs two requests at the same time
class LiveTracker with WidgetsBindingObserver {
  final MotoTrackApi api;
  final void Function(List<LiveDevice> devices) onDevices;
  final void Function(List<Map<String, dynamic>> events)? onEvents;
  final void Function(Object error)? onError;

  /// Poll only one vehicle (detail / follow screen). null = all vehicles.
  final int? deviceId;

  static const _fast = Duration(seconds: 5); // something is moving
  static const _medium = Duration(seconds: 15);
  static const _slow = Duration(seconds: 30); // everything parked / offline

  int? _lastTime;
  Timer? _timer;
  bool _running = false;
  bool _busy = false;
  int _idleRounds = 0;
  Duration _interval = _fast;

  LiveTracker({
    required this.api,
    required this.onDevices,
    this.onEvents,
    this.onError,
    this.deviceId,
  });

  void start() {
    if (_running) return;
    _running = true;
    WidgetsBinding.instance.addObserver(this);
    _tick(); // first request right away
  }

  void stop() {
    _running = false;
    _timer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      if (_running) {
        _timer?.cancel();
        _interval = _fast;
        _tick();
      }
    } else {
      _timer?.cancel(); // background: stop hitting the server
    }
  }

  Future<void> _tick() async {
    if (!_running || _busy) return;
    _busy = true;
    try {
      final res = await api.getLatest(time: _lastTime, deviceId: deviceId);
      _lastTime = res.time;

      if (res.items.isNotEmpty) onDevices(res.items);
      if (res.events.isNotEmpty) onEvents?.call(res.events);

      _adaptInterval(res.items);
    } catch (e) {
      onError?.call(e);
      if (e is ApiAuthException) {
        stop();
        return;
      }
      _interval = _medium; // back off a little on network errors
    } finally {
      _busy = false;
    }

    if (_running) _timer = Timer(_interval, _tick);
  }

  void _adaptInterval(List<LiveDevice> changed) {
    final anyMoving = changed.any((d) => d.isMoving);
    if (anyMoving) {
      _idleRounds = 0;
      _interval = _fast;
    } else {
      _idleRounds++;
      _interval = _idleRounds > 12 ? _slow : (_idleRounds > 4 ? _medium : _fast);
    }
  }
}
