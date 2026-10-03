import 'dart:convert';

import 'package:http/http.dart' as http;

import '../models/live_device.dart';

/// Thin client for the MotoTrack portal API (https://mototrack24.com/api/...).
/// The app only talks to the portal, never to the tracker server (gps.mototrack24.com).
class MotoTrackApi {
  static const String baseUrl = 'https://mototrack24.com/api';

  final String userApiHash; // from the login API
  final http.Client _client;

  MotoTrackApi(this.userApiHash, {http.Client? client})
      : _client = client ?? http.Client();

  Uri _uri(String path, [Map<String, String>? query]) => Uri.parse('$baseUrl/$path')
      .replace(queryParameters: {'user_api_hash': userApiHash, ...?query});

  Future<dynamic> _get(String path, [Map<String, String>? query]) async {
    final res = await _client
        .get(_uri(path, query), headers: {'Accept': 'application/json'})
        .timeout(const Duration(seconds: 15));

    if (res.statusCode == 401) throw ApiAuthException();
    if (res.statusCode != 200) {
      throw ApiException('HTTP ${res.statusCode}: ${res.body}');
    }
    return jsonDecode(res.body);
  }

  /// Full list, used once when the map opens.
  /// Response is grouped: [{ "id":0, "title":"Ungrouped", "items":[ {device}, ... ] }, ...]
  Future<List<LiveDevice>> getAllDevices() async {
    final data = await _get('get_devices');
    final devices = <LiveDevice>[];
    for (final group in (data as List)) {
      for (final item in (group['items'] as List? ?? [])) {
        devices.add(LiveDevice.fromJson(Map<String, dynamic>.from(item)));
      }
    }
    return devices;
  }

  /// Only the devices that changed since [time] (unix seconds) + new events.
  /// Pass [deviceId] to poll a single vehicle (detail / follow screen).
  Future<LatestResult> getLatest({int? time, int? deviceId}) async {
    final query = <String, String>{};
    if (time != null) query['time'] = '$time';
    if (deviceId != null) query['id'] = '$deviceId';

    final data = Map<String, dynamic>.from(await _get('get_devices_latest', query));

    final items = (data['items'] as List? ?? [])
        .map((e) => LiveDevice.fromJson(Map<String, dynamic>.from(e)))
        .toList();
    final events = (data['events'] as List? ?? [])
        .map((e) => Map<String, dynamic>.from(e))
        .toList();

    return LatestResult(items, events, (data['time'] as num?)?.toInt() ?? 0);
  }

  void dispose() => _client.close();
}

class ApiException implements Exception {
  final String message;
  ApiException(this.message);
  @override
  String toString() => message;
}

class ApiAuthException extends ApiException {
  ApiAuthException() : super('Session expired, please log in again');
}
