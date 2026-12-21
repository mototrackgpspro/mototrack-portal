# MotoTrack ERP API  (`/erp-api/v1`)

Made for Nawab / Turbomill ERP (80 trucks). It is **separate** from the MotoTrack app API (`/api/...`):
own folder (`app/ErpApi`), own routes (`routes/erp_api.php`), own tokens. Nothing in `/api` was changed.

* HTTPS + JSON. Base URL: `https://mototrack24.com/erp-api/v1`
* **All times are UTC, ISO 8601**, e.g. `2026-11-01T08:30:00Z`. Request times may also carry an offset (`+06:00`); no zone = UTC.
* lat / lng are WGS84 (like Google Maps). Speed is km/h, heading 0-359 degrees.
* An answer comes within 10 seconds. A call that is too slow is cut after 9 seconds with a JSON error (`TIMEOUT`).
* Only the devices of the client's account can be seen. Trucks keep the IMEI they have today.

## 1. Login (access token + refresh token)

```
POST /auth/token        {"client_id": "...", "client_secret": "..."}
POST /auth/refresh      {"refresh_token": "..."}
```
Answer:
```json
{ "token_type": "Bearer", "access_token": "erpa_...", "expires_in": 14400,
  "expires_at": "2026-11-02T12:00:00Z", "refresh_token": "erpr_...", "refresh_expires_in": 2592000 }
```
* The access token lives **4 hours** (the spec asked for at least 2). Refresh before it ends.
* A refresh token works **once** and is replaced by a new pair. It lives 30 days.
* Every other call needs the header `Authorization: Bearer <access_token>`.

## 2. Endpoints

| # | Call | Spec item |
|---|------|-----------|
| 1 | `GET /devices` | Device list |
| 2 | `GET /locations` | Live location of every vehicle, one call |
| 3 | `GET /track?imei=&from=&to=[&page=&page_size=]` | Track history (max 24 h per call, paged) |
| 4 | `GET /parking?imei=a,b&from=&to=[&min_duration_sec=120]` | Stop / parking report (max 7 days, 20 IMEIs) |
| 5 | `PUT /devices/{imei}` `{"plate_number": "...", "device_name": "..."}` | Device update |
| 6 | Webhook (we POST to your URL) | Alerts |
| 7 | `GET /mileage?imei=&date=YYYY-MM-DD[&tz=Asia/Dhaka]` | Daily km |
| 8 | `GET /geofences[?imei=]`, `GET /geofences/{id}`, `POST /geofences`, `PUT /geofences/{id}`, `DELETE /geofences/{id}` | Geofences + enter / exit alerts |

### `GET /devices`
`imei, plate_number, device_name, model, sim_number, activated_at, expires_at, enabled`

### `GET /locations`
Per device: `imei, lat, lng, gps_time, heartbeat_time, speed_kmh, heading_deg, ignition_on, online, odometer_km, satellites, external_power_on, backup_battery_pct`

* `gps_time` = when the GPS fix was taken. `heartbeat_time` = last time the device talked to the server.
  They are separate: a device can be online with a very old `gps_time`.
* `lat` / `lng` are `null` while a device has never had a fix. `ignition_on`, `satellites`, `external_power_on`,
  `backup_battery_pct`, `odometer_km` are `null` when the tracker does not report them.
* `external_power_on = false` means the vehicle battery wire is cut or removed.

### `GET /track`
`items[]`: `gps_time, lat, lng, speed_kmh, heading_deg, ignition_on`. Oldest first.
`page` starts at 1, `page_size` up to 5000 (default 1000). `has_more` / `next_page` tell if there is another page.
Only points with a valid GPS fix are returned.

### `GET /parking`
`items[]`: `imei, start_time, end_time, duration_sec, lat, lng, ignition_on` (+ `ongoing`).
A stop is a time when the vehicle is slower than the "moving" speed of that device (default 6 km/h), at least
`min_duration_sec` long (default 120, minimum 30). `ignition_on` is true when the ignition was on at any point of the stop
(an idling stop). `ongoing: true` = still stopped at the last point we have.

### `PUT /devices/{imei}`
Send `plate_number` and / or `device_name` (max 100 characters). The answer is the updated device (same fields as `/devices`).

### `GET /mileage`
`distance_km` for one calendar day. The day is a **Bangladesh day** unless `tz` is given (`tz=UTC` for a UTC day).
The answer shows the exact `from` / `to` (UTC) that were used.

### Geofences
A geofence belongs to the account (the same geofences the user sees in MotoTrack).
```json
POST /geofences
{ "name": "Gazipur depot", "type": "circle", "center": {"lat": 23.99, "lng": 90.42}, "radius": 300,
  "color": "#ff4f01", "imeis": ["865..."], "alert": "both" }

{ "name": "Factory yard", "type": "polygon",
  "polygon": [{"lat": 23.80, "lng": 90.41}, {"lat": 23.81, "lng": 90.42}, {"lat": 23.79, "lng": 90.43}],
  "imeis": ["865...", "866..."], "alert": "exit" }
```
* `radius` is in metres (10 - 200000). A polygon has 3 - 500 points.
* `imeis` = devices to watch, `alert` = `enter`, `exit`, `both` or `none` (default `both` when `imeis` are given).
  This is kept in one MotoTrack alert rule named `[ERP] <name>`; its alerts come to the webhook as
  `geofence_enter` / `geofence_exit` (with `geofence_id` and `geofence_name`). Rules made by hand in MotoTrack are not changed.
* `PUT` takes the same fields, all optional. `DELETE` removes the geofence and its `[ERP]` rule.
* The answer (and every item of `GET /geofences`): `id, name, type, active, color, center, radius, polygon, alert, imeis, created_at, updated_at`.
* `GET /geofences?imei=` = geofences that alert for that device.

### Alerts (webhook)
Give us an `https://` URL. We POST JSON to it right after the alert is created:
```json
{ "event_id": 1234, "imei": "865...", "type": "power_cut", "time": "2026-11-01T08:30:00Z",
  "lat": 24.47, "lng": 90.06, "message": "External Power Disconnected", "speed_kmh": 0,
  "device_name": "DM TA 13-0013", "plate_number": "DM TA 13-0013", "geofence_id": null, "geofence_name": null }
```
`type` is one of `power_cut` (power cut or tracker removed), `backup_battery_low`, `overspeed`, `long_idle`,
`geofence_enter`, `geofence_exit`. Headers: `X-Event-Id`, `X-Signature: sha256=<HMAC-SHA256 of the body, key = webhook secret>`.
Answer with any 2xx. Otherwise we retry the same alert every few seconds (up to 20 times). An alert only exists if the
matching alert rule is set up for the truck in MotoTrack (power cut, overspeed, long idle, geofence, low battery).

## 3. Errors

Always JSON: `{"error": {"code": "TOKEN_EXPIRED", "message": "..."}}`

| HTTP | code | meaning |
|------|------|---------|
| 401 | `TOKEN_MISSING` | no `Authorization: Bearer` header |
| 401 | `TOKEN_INVALID` | token is wrong or was replaced |
| 401 | `TOKEN_EXPIRED` | access token ended: call `/auth/refresh` |
| 401 | `INVALID_CREDENTIALS` | wrong `client_id` / `client_secret` |
| 403 | `CLIENT_DISABLED` | the API client is switched off |
| 404 | `DEVICE_NOT_FOUND` | IMEI is not in this account |
| 404 | `GEOFENCE_NOT_FOUND` | geofence id is not in this account |
| 404 | `NOT_FOUND` | no such endpoint |
| 422 | `INVALID_PARAMETER` | missing or wrong parameter (message says which) |
| 422 | `RANGE_TOO_LARGE` | time range longer than allowed |
| 429 | `RATE_LIMITED` | too many calls; wait `Retry-After` seconds |
| 500 | `INTERNAL_ERROR` | unexpected error on our side |
| 504 | `TIMEOUT` | the call took too long: use a smaller range |

## 4. Limits

* **120 requests per minute** per client (answers carry `X-RateLimit-Limit` / `X-RateLimit-Remaining`). Needed by the ERP:
  `/locations` once per 3 minutes, `/track` up to 150 per night, so there is plenty of room. Can be raised per client.
* Login: 20 attempts per minute per IP.
* Track history is kept as long as MotoTrack keeps position history (needs 95 days).

## 5. Test / live account (server side)

```bash
php artisan erp:client create --user=<mototrack user id of the ERP account> --name="Turbomill ERP" --webhook=https://erp.example.com/gps/alerts
php artisan erp:client list
php artisan erp:client secret --id=<client_id>      # new secret, old tokens stop
php artisan erp:client disable --id=<client_id>
```

Example:
```bash
curl -s -X POST https://mototrack24.com/erp-api/v1/auth/token -H 'Content-Type: application/json' \
     -d '{"client_id":"erp_xxx","client_secret":"yyy"}'
curl -s https://mototrack24.com/erp-api/v1/locations -H 'Authorization: Bearer erpa_...'
curl -s "https://mototrack24.com/erp-api/v1/track?imei=865...&from=2026-11-01T00:00:00Z&to=2026-11-01T23:59:59Z" -H 'Authorization: Bearer erpa_...'
```

## 6. Alert sender (supervisor)

```ini
[program:erp-alerts]
command=php /var/www/mototrack/artisan erp:dispatch-alerts --loop --sleep=5
user=www-data
autostart=true
autorestart=true
stdout_logfile=/var/www/mototrack/storage/logs/erp-alerts.log
```
