# Regional Head & Sales roles (MotoTrack)

Two new user roles with their own restricted panel. It uses the same look as the admin panel,
with its own menu. Admin, Manager and normal user/customer panels are **not changed**.

## What each role can do

| | Regional Head | Sales |
|---|---|---|
| Which customers | All customers of **their region** | Only **due** customers of their region |
| Customer details (email, phone, type, sub-region) | Yes | Yes |
| Customer vehicle details | Yes, including **SIM number** | Yes (no SIM number) |
| Customer payment history | Yes (per customer + region Payments page) | No |
| Edit vehicle | **Only icon and plate number** | No |
| Location history (map + table, vehicle filter) | No | Yes |
| All event history (vehicle, type and date filters) | No | Yes |
| Live status: search a vehicle, current location on the map and what is wrong (offline, power cut, engine blocked, no GPS, expired, deactivated) | No | Yes |
| Reports (Daily, Monthly, Hourly, Location, Engine, Speed, Trip, Last Location, Activity, Movement) | Yes, read-only, region vehicles | No |
| Take payment | **Online only, via DGePay** | **Online only, via DGePay** |
| Manual / cash payment, delete, other edits | No | No |

- **Region:** a staff user's region is the Region set on their own account, and a customer's region is the Region on the customer's account. A staff user without a region sees nothing.
- **"Due":** a vehicle is due when it has no paid order in the current month. This is the same rule as the Payment Status column in the admin Devices list.
- **Blocked pages:** staff users can't open any other page (map, admin, reports, ...). They are sent back to their dashboard.
- **DGePay payments:** a payment taken by staff is created for the **customer**. The customer gets the normal DGePay confirmation SMS, and the vehicles are renewed automatically. Each payment started by staff is also written to the Laravel log with the staff user id.

## Files

New module (all new code): `staff/`

```
staff/src/StaffServiceProvider.php     routes, views, menu fence
staff/src/Roles.php                    role ids 7 = Regional Head, 8 = Sales
staff/src/Scope.php                    region / due-customer filtering
staff/src/VehicleRows.php
staff/src/VehicleDiagnosis.php         live status / problem detection
staff/src/Http/Middleware/StaffFence.php   keeps staff users inside /staff
staff/src/Http/Middleware/StaffRole.php
staff/src/Http/Controllers/*.php       Dashboard, Customers, Vehicles, Payments, History
staff/routes/web.php                   /staff/...
staff/resources/views/...
```

Small additions to existing files (nothing removed):

| File | Change |
|---|---|
| `composer.json` | autoload `"Staff\\": "staff/src/"` |
| `config/app.php` | provider `\Staff\StaffServiceProvider::class` |
| `Tobuli/Helpers/Helper.php` | role dropdown: `7` Regional Head, `8` Sales |
| `Tobuli/Services/PermissionService.php` | roles 7 and 8 use normal-user permissions |
| `Tobuli/Validation/ClientFormValidator.php` | allow role 7 and 8 |
| `resources/lang/en/admin.php` | role names `group_7`, `group_8` |
| `Tobuli/Views/Admin/Layouts/default.blade.php` | staff users get the staff menu; everyone else unchanged |
| `Tobuli/Entities/User.php` | on the distance report pages only, a Regional Head's vehicles = his region's vehicles |

## Install on the VPS

1. Upload the `staff/` folder and the 7 changed files, keeping the same paths.
2. Run:

   ```bash
   cd /var/www/mototrack
   composer dump-autoload
   php artisan config:clear
   php artisan route:clear
   php artisan view:clear
   ```

3. No database change is needed.

## Create staff users

In Admin → **Users → Add**:

- **Group:** Regional Head or Sales
- **Region:** the region they manage (must match the Region on the customers)
- email and password as usual

After login they go straight to `/staff`.

## Pages

| URL | Who |
|---|---|
| `/staff` | dashboard, both roles |
| `/staff/customers`, `/staff/customers/{id}` | both roles (Sales: due customers only) |
| `/staff/vehicles`, `/staff/vehicles/{id}/edit` | Regional Head |
| `/staff/payments` | Regional Head |
| `/staff/history/locations`, `/staff/history/events` | Sales |
| `/staff/live` | Sales |
| `/staff/pay` | both roles (DGePay only) |

## Remove / disable

Take out the provider line in `config/app.php` and run `php artisan config:clear`.
Staff users then act like normal users with no devices.
