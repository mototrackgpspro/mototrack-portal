# Live Tracking — Socket.IO Code

> ## Where the issue was (marked below with `ISSUE`)
>
> | # | Where | Problem | Fix |
> |---|---|---|---|
> | **1 (main)** | `configuration.dart` → `liveSocketUrl` | The app connected to **`https://mototrack24.com`**, but the GPSWox portal and its socket server (behind Nginx `/socket.io`) run on **`gps.mototrack24.com`**. The app was joining a room on a server that never receives your devices' positions. | `static const liveSocketUrl = 'https://gps.mototrack24.com';` |
> | **2 (server, not in this file)** | `PositionsWriter.php` / Redis | The server never published positions to the socket at all, so nothing would arrive even on the right host. Fixed on the server: the new `App\Events\DevicePositionBroadcast` publishes a `position` event to room `md5('user_<id>')` on every new position. | Already added on the server (see step 4 in *How it works*). |
> | 3 (debug only) | `vehicle_live_socket_service.dart` → `emitWithAck('join', …)` | `socket/socket.js` handles `join` without an ack callback, so `Live socket join reply` is **never** printed. This is expected, not an error — the room is still joined. | Use `socket.emit('join', room);` |
> | 4 (minor) | `configuration.dart` → `baseUrl` | API uses `http://` while the socket uses `https://`. Works, but use `https://` for both. | `"https://gps.mototrack24.com/api"` |
>
> Everything else (parsing, rooms, reconnect/rejoin, device-id routing, page lifecycle) was correct and did not need changes.


All the code behind live vehicle tracking over Socket.IO, collected in one place.

## How it works

1. **Login** returns `userId`. It is saved in GetStorage as `user_id`, both on sign-in and on the splash screen's automatic re-login.
2. The **track page** opens and calls `/vehicle-details` once, to get the recent trail, address and status.
3. It then calls `VehicleLiveSocketService.track(vehicleApiId)`.
4. The **service** connects to `https://mototrack24.com`  <!-- ISSUE #1: must be https://gps.mototrack24.com --> (path `/socket.io`, websocket transport). Server: Socket.IO v2. Client: `socket_io_client` 1.x.
5. On every connect, including reconnects, it emits `join` with the room `md5('user_<userId>')`.
6. Each `position` event (one item or a list) is parsed. It is dropped if it's at 0,0 or older than the last fix, and otherwise sent to the stream for its device `id`.
7. The page passes each fix to `_onNewFix`, the same road-snapped car animation used for API fixes.
8. When the page is covered, the app goes to the background, or the page closes, the page stops listening. The socket is closed once no vehicle is tracked.

### Expected `position` payload

```json
{"id": 4, "lat": 24.4753, "lng": 90.060192, "speed": 26, "course": 321,
 "online": "online", "timestamp": 1790493116}
```

| Field | Meaning |
|---|---|
| `id` | Device id: the same as the `/vehicles` item `id` (`VehicleInfo.vehicleApiId`) |
| `lat`, `lng` | Position (0,0 = no fix, skipped) |
| `speed` | km/h |
| `course` | Heading 0–360 |
| `online` | `online` (moving) · `engine` (engine on, stopped) · `ack` (engine off) · `offline` |
| `timestamp` | Unix seconds of the GPS fix |

---

## 1. `pubspec.yaml`

```yaml
dependencies:
  socket_io_client: ^1.0.2   # 1.x = compatible with the portal's Socket.IO v2 server
  crypto: ^3.0.3
```

## 2. `lib/core/network/configuration.dart`

```dart
class API {
  static final String baseUrl = "http://gps.mototrack24.com/api";   // ISSUE #4 (minor): prefer https://

  /// Socket.IO (v2) server pushing live vehicle positions (see
  /// VehicleLiveSocketService) — same origin as the web map; Nginx forwards
  /// /socket.io to the socket server.
  // ==================== ISSUE #1 (main cause) ====================
  // WRONG: static const liveSocketUrl = 'https://mototrack24.com';
  // The socket server runs on the GPS portal host, not the main website.
  static const liveSocketUrl = 'https://gps.mototrack24.com';   // FIXED
  // ===============================================================
  static const liveSocketPath = '/socket.io';
  // ...
}
```

## 3. `lib/core/network/vehicle_live_socket_service.dart` (full file)

```dart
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

// One `position` push from the portal's live socket, e.g.
// {"id":42,"lat":24.21,"lng":90.41,"speed":6,"course":353,
//  "online":"online","timestamp":1790074829}
class VehicleLiveFix {
  // The portal's device id — the same id /vehicles and /vehicle-details use
  // (VehicleInfo.vehicleApiId).
  final int deviceId;
  final double lat;
  final double lng;
  final double? speed;
  final double? course;
  // online | offline | ack | engine
  final String? status;
  // The GPS fix time — what the track page animates over (see
  // VehicleTrackPage._onNewFix).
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

  // Moving, or stopped with the engine running — the portal's two statuses
  // that mean ignition on. Null when the status doesn't say either way.
  bool? get ignitionOn => switch (status) {
    'online' || 'engine' => true,
    'ack' => false,
    _ => null,
  };

  // Returns null (rather than throwing) for a payload this client doesn't
  // understand, so one malformed item can't take the listener down.
  static VehicleLiveFix? fromJson(Map<String, dynamic> json) {
    final deviceId = _intOrNull(json['id']);
    final lat = _doubleOrNull(json['lat']);
    final lng = _doubleOrNull(json['lng']);
    if (deviceId == null || lat == null || lng == null) return null;
    // 0,0 is the tracker's "no fix" placeholder, not a real position.
    if (lat == 0 && lng == 0) return null;
    final timestamp = _intOrNull(json['timestamp']);
    return VehicleLiveFix(
      deviceId: deviceId,
      lat: lat,
      lng: lng,
      speed: _doubleOrNull(json['speed']),
      course: _doubleOrNull(json['course']),
      status: json['online']?.toString(),
      fixTime: timestamp == null || timestamp == 0
          ? null
          : DateTime.fromMillisecondsSinceEpoch(timestamp * 1000),
    );
  }
}

abstract class VehicleLiveSocketService {
  // Returns a broadcast stream of live fixes for [deviceId], connecting on
  // first use. The socket reconnects on its own and rejoins after each
  // reconnect, so the stream stays alive across drops and callers never
  // need to retry.
  Stream<VehicleLiveFix> track(int deviceId);

  // Stops tracking [deviceId], and closes the socket once nothing is left
  // tracked. Safe to call even if track() was never called.
  void stop(int deviceId);
}

// The portal publishes every position of a user's devices to one room,
// md5('user_<id>'), so a single socket serves every tracked vehicle; fixes
// are routed to each vehicle's stream by device id.
class VehicleLiveSocketServiceImplement extends VehicleLiveSocketService {
  io.Socket? _socket;
  final _controllers = <int, StreamController<VehicleLiveFix>>{};
  // deviceId -> last fix time shown, to drop out-of-order pushes.
  final _lastFixTimes = <int, DateTime>{};

  @override
  Stream<VehicleLiveFix> track(int deviceId) {
    final existing = _controllers[deviceId];
    if (existing != null) return existing.stream;

    final controller = StreamController<VehicleLiveFix>.broadcast(
      onCancel: () => stop(deviceId),
    );
    _controllers[deviceId] = controller;
    Helpers.printData('Live socket tracking device id $deviceId');
    _socket ??= _connect();
    return controller.stream;
  }

  @override
  void stop(int deviceId) {
    final controller = _controllers.remove(deviceId);
    if (controller != null && !controller.isClosed) controller.close();
    _lastFixTimes.remove(deviceId);
    if (_controllers.isEmpty) {
      _socket?.dispose();
      _socket = null;
    }
  }

  // Null when no user id is stored (see the login model's userId) — there's
  // no room to join without it.
  io.Socket? _connect() {
    final userId = _intOrNull(box.read('user_id'));
    if (userId == null) {
      Helpers.printData('Live socket not started: no user_id in storage');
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
          // socket_io_client 1.x caches connections per URL — without this
          // a socket disposed on leaving the page would be handed back,
          // dead, on the next track().
          .enableForceNew()
          .build(),
    );
    // Fires on the first connect and after every reconnect — the server
    // forgets rooms when the connection drops, so it's joined again.
    socket.onConnect((_) {
      Helpers.printData('Live socket connected, joining $room');
      // ISSUE #3 (debug only): socket/socket.js never acks 'join', so the
      // emitWithAck callback below never fires. Plain emit is enough:
      //   socket.emitWithAck('join', room, ack: (reply) => ...);   // old
      socket.emit('join', room);                                  // FIXED
    });
    socket.onConnectError(
      (e) => Helpers.printData('Live socket connect error: $e'),
    );
    socket.onDisconnect(
      (reason) => Helpers.printData('Live socket disconnected: $reason'),
    );
    socket.on('position', _onPosition);
    // Debug: every packet the server sends, whatever the event name — shows
    // whether anything at all arrives after connecting, not just `position`.
    socket.io.on(
      'packet',
      (packet) => Helpers.printData('Live socket packet: $packet'),
    );
    socket.connect();
    return socket;
  }

  void _onPosition(dynamic data) {
    Helpers.printData('Live socket position: ${jsonEncode(data)}');
    // One device, or a batch of them.
    final items = data is List ? data : [data];
    for (final item in items) {
      try {
        final decoded = item is String ? jsonDecode(item) : item;
        if (decoded is! Map) continue;
        final fix = VehicleLiveFix.fromJson(Map<String, dynamic>.from(decoded));
        if (fix == null) {
          Helpers.printData('Live socket position skipped (no id/lat/lng or 0,0)');
          continue;
        }
        final controller = _controllers[fix.deviceId];
        if (controller == null || controller.isClosed) {
          Helpers.printData(
            'Live socket position for device ${fix.deviceId} ignored — '
            'tracking ${_controllers.keys.toList()}',
          );
          continue;
        }
        final fixTime = fix.fixTime;
        if (fixTime != null) {
          final last = _lastFixTimes[fix.deviceId];
          if (last != null && fixTime.isBefore(last)) {
            Helpers.printData(
              'Live socket position for device ${fix.deviceId} ignored — '
              'older than the last one shown',
            );
            continue;
          }
          _lastFixTimes[fix.deviceId] = fixTime;
        }
        controller.add(fix);
      } catch (e) {
        Helpers.printData('Live socket payload parse failed: $e');
      }
    }
  }
}
```

## 4. `lib/core/app_component/app_component.dart` (DI registration)

```dart
import '../network/vehicle_live_socket_service.dart';

// inside the locator setup:
  locator.registerLazySingleton<VehicleLiveSocketService>(
        () => VehicleLiveSocketServiceImplement(),
  );
```

## 5. `lib/features/login/data/models/login_model.dart` (`userId` added)

```dart
class LoginModel {
  int? status;
  int? userId;
  String? userApiHash;
  Map<String, Permission?>? permissions;

  LoginModel({
    this.status,
    this.userId,
    this.userApiHash,
    this.permissions,
  });

  factory LoginModel.fromJson(Map<String, dynamic> json) => LoginModel(
    status: json["status"] as int?,
    userId: (json["userId"] as num?)?.toInt(),
    userApiHash: json["user_api_hash"] as String?,
    permissions: (json["permissions"] as Map<String, dynamic>?)?.map(
          (k, v) => MapEntry(
        k,
        v != null
            ? Permission.fromJson(v as Map<String, dynamic>)
            : null,
      ),
    ),
  );

  Map<String, dynamic> toJson() => {
    "status": status,
    "userId": userId,
    "user_api_hash": userApiHash,
    "permissions": permissions?.map(
```

## 6. Saving `user_id` at login

`lib/features/login/presentation/bloc/signin_bloc.dart`

```dart
        await box.write("user_api_hash", loginModel.userApiHash);
        await box.write("user_id", loginModel.userId);
```

`lib/features/splash_screen/presentation/view/splash_screen.dart` (automatic re-login)

```dart
            ? jsonDecode(rawResponse) as Map<String, dynamic>
            : rawResponse as Map<String, dynamic>;
        if (body["status"] != 1) return false;
        final loginModel = LoginModel.fromJson(body);
        box.write("user_api_hash", loginModel.userApiHash);
        box.write("user_id", loginModel.userId);
        return true;
      });
```

## 7. `lib/features/vehicle/presentation/ui/vehicle_track_page.dart` (live-tracking parts)

The car animation (`_onNewFix`, `_enqueueDrive`, road snapping, polyline) is unchanged and not repeated here. Below are only the parts that connect the page to the socket.

### Imports

```dart
import 'package:intl/intl.dart';
import '../../../../core/network/vehicle_live_socket_service.dart';
```

### Fields

```dart
  // The live feed only starts after a /vehicle-details response (see
  // _startLive), so a failed fetch is retried after this long.
  static const _fetchRetryDelay = Duration(seconds: 5);

  // ...

  Timer? _fetchRetryTimer;
  StreamSubscription<VehicleLiveFix>? _liveSubscription;
  // From the latest /vehicle-details response — live fixes carry neither,
  // but both still decide the marker color (see _onLiveFix).
  String? _apiStatus;
  DateTime? _expiresAt;
```

### `initState` — one `/vehicle-details` fetch on open (no polling timer)

```dart
    if (vehicleApiId != null) {
      final bloc = locator<VehicleDetailsBloc>();
      _vehicleDetailsBloc = bloc;
      _detailsSubscription = bloc.stream.listen(_onDetailsState);
      _fetch();
    }
```

### Lifecycle — stop when hidden, resume when shown

```dart
  @override
  void didPushNext() {
    _coveredByPage = true;
    _stopLive();
  }

  @override
  void didPopNext() {
    _coveredByPage = false;
    _resumeLive();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final inBackground = state != AppLifecycleState.resumed;
    if (inBackground == _inBackground) return;
    _inBackground = inBackground;
    inBackground ? _stopLive() : _resumeLive();
  }

  void _stopLive() {
    _fetchRetryTimer?.cancel();
    _fetchRetryTimer = null;
    _liveSubscription?.cancel();
    _liveSubscription = null;
  }

  // Re-fetches first so the marker catches up on wherever the vehicle went
  // while the page was hidden; that response rejoins the socket room (see
  // _onDetailsState).
  void _resumeLive() {
    if (!_isActive) return;
    _fetch();
  }

  // Starts listening for this vehicle's live fixes — a no-op while already
  // listening. Only called once a /vehicle-details response has been
  // handled, so the first one's tail is seeded before any live fix queues
  // behind it.
  void _startLive() {
    final vehicleApiId = _vehicle.vehicleApiId;
    if (vehicleApiId == null || _liveSubscription != null || !_isActive) {
      return;
    }
    _liveSubscription = locator<VehicleLiveSocketService>()
        .track(vehicleApiId)
        .listen(_onLiveFix);
  }
```

### `/vehicle-details` response → then start live; live fix → same animation

```dart
  // Retries a failed fetch while the live feed hasn't started yet — it
  // waits for a response (see _startLive).
  void _scheduleFetchRetry() {
    if (_fetchRetryTimer != null || _liveSubscription != null) return;
    _fetchRetryTimer = Timer(_fetchRetryDelay, () {
      _fetchRetryTimer = null;
      _fetch();
    });
  }

  // Reacts to each /vehicle-details response — on open and on coming back
  // to the page. The first one seeds the tail; each one refreshes the
  // stats and position, then (re)joins the live socket room.
  void _onDetailsState(VehicleDetailsState state) {
    // A response that lands after the user left (or covered) the page is
    // dropped rather than animating a map nobody is looking at.
    if (state.isLoading || !state.hasLoadedOnce || !_isActive) return;
    final item = state.item;
    if (item == null) {
      if (state.errorMessage != null) _scheduleFetchRetry();
      return;
    }
    _apiStatus = item.status;
    _expiresAt = DateTime.tryParse(item.expirationDate?.toString() ?? '');
    final lat = double.tryParse(item.lat ?? '');
    final lng = double.tryParse(item.lng ?? '');
    if (lat == null || lng == null) {
      _startLive();
      return;
    }

    setState(() {
      final speedUnit = (item.speedUnit == null || item.speedUnit == 'kph')
          ? 'km/h'
          : item.speedUnit!;
      if (item.speed != null) _speedText = '${item.speed} $speedUnit';
      if (item.lastPositionTime != null) {
        _lastUpdateText = item.lastPositionTime!;
      }
      final engineStatus = item.engineStatus;
      if (engineStatus is bool) _ignitionOn = engineStatus;
      if (item.address != null && item.address!.isNotEmpty) {
        _addressText = item.address!;
      }
    });
    // Recolors the marker when the vehicle starts/stops moving, goes
    // offline, etc.
    _updateMarkerStatus(
      vehicleMarkerStatusFrom(
        apiStatus: item.status,
        speed: item.speed,
        ignitionOn: _ignitionOn,
        expiresAt: _expiresAt,
      ),
    );
    _seedTailIfNeeded(item.tail);
    final tailLast = item.tail?.lastOrNull;
    final tailLat = double.tryParse(tailLast?.lat ?? '');
    final tailLng = double.tryParse(tailLast?.lng ?? '');
    if (tailLat != null && tailLng != null) {
      _tailLastPosition = LatLng(tailLat, tailLng);
    }

    // item.lastPositionStamp is the fix's own timestamp, in whole seconds
    // since epoch — falls back to receipt time only if the response
    // somehow omitted it.
    final lastPositionStamp = item.lastPositionStamp;
    final fixTime = lastPositionStamp != null
        ? DateTime.fromMillisecondsSinceEpoch(lastPositionStamp * 1000)
        : DateTime.now();
    _onNewFix(LatLng(lat, lng), fixTime);
    _startLive();
  }

  // Each `position` push from the live socket — goes through the same
  // _onNewFix as a /vehicle-details fix, so the marker drives it exactly
  // the same way.
  void _onLiveFix(VehicleLiveFix fix) {
    if (!_isActive) return;
    setState(() {
      final speed = fix.speed;
      if (speed != null) _speedText = '${speed.round()} km/h';
      final ignition = fix.ignitionOn;
      if (ignition != null) _ignitionOn = ignition;
      final fixTime = fix.fixTime;
      if (fixTime != null) {
        _lastUpdateText = DateFormat(
          'dd MMM yyyy, hh:mm:ss a',
        ).format(fixTime);
      }
    });
    // Expired and power-cut come only from /vehicle-details and still
    // override everything; otherwise the fix's own status decides, since a
    // stale /vehicle-details status no longer applies.
    final apiStatus = (_apiStatus ?? '').toLowerCase();
    final String? status;
    if (apiStatus.contains('expire') || apiStatus.contains('power')) {
      status = _apiStatus;
    } else if (fix.status == 'offline') {
      status = 'offline';
    } else {
      status = null;
    }
    _updateMarkerStatus(
      vehicleMarkerStatusFrom(
        apiStatus: status,
        speed: fix.speed,
        ignitionOn: _ignitionOn,
        expiresAt: _expiresAt,
      ),
    );
    _onNewFix(LatLng(fix.lat, fix.lng), fix.fixTime ?? DateTime.now());
  }

  void _updateMarkerStatus(VehicleMarkerStatus markerStatus) {
    if (markerStatus == _markerStatus) return;
    _markerStatus = markerStatus;
    _loadMarkerIcon();
  }
```

### `dispose`

```dart
  @override
  void dispose() {
    _stopLive();
    appRouteObserver.unsubscribe(this);
    // ...
  }
```

---

## Debug log lines

With `AppMode.DATA_PRINT_ON_OFF = true` the service prints:

| Log | Meaning |
|---|---|
| `Live socket tracking device id N` | Page started listening for vehicle N |
| `Live socket not started: no user_id in storage` | Log in again so `user_id` gets saved |
| `Live socket packet: {type: 0, nsp: /}` | Connected (every incoming packet is logged) |
| `Live socket connected, joining <md5>` | Joining the room |
| *(no `Live socket position` lines at all)* | Was the reported symptom: wrong host (ISSUE #1) + server not publishing (ISSUE #2) |
| `Live socket join reply: ...` | Never printed — the server does not ack `join` (ISSUE #3, not an error) |
| `Live socket position: {...}` | Raw `position` payload received |
| `... ignored — tracking [N]` | Position was for another vehicle |
| `... skipped (no id/lat/lng or 0,0)` | Invalid payload |
| `Live socket connect error: ...` / `disconnected: ...` | Connection problems |

The `packet` and `join reply` logs are debug-only, so remove them before a release build.
