<?php namespace App\Http\Controllers\Admin;

use App\Events\Device\DeviceDisabled;
use App\Events\Device\DeviceEnabled;
use App\Exceptions\ResourseNotFoundException;
use Carbon\Carbon;
use CustomFacades\Repositories\DeviceRepo;
use CustomFacades\Repositories\UserRepo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\Device;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\Order;
use Tobuli\Entities\Subscription;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Exporters\EntityManager\Device\ExportManager;
use Tobuli\Helpers\Tracker;
use Tobuli\Importers\Device\DeviceImporter;
use Tobuli\Importers\Importer;
use Tobuli\Repositories\Device\DeviceRepositoryInterface as DeviceRepoInterface;
use Tobuli\Services\DeviceService;
use Tobuli\Validation\ClientFormValidator;

class ObjectsController extends BaseController
{
    /**
     * @var ClientFormValidator
     */
    private $clientFormValidator;

    private $section = 'objects';

    private $deviceService;

    /**
     * @var DeviceRepoInterface
     */
    private $device;

    function __construct(
        ClientFormValidator $clientFormValidator,
        DeviceService $deviceService,
        DeviceRepoInterface $device
    ) {
        parent::__construct();
        $this->clientFormValidator = $clientFormValidator;
        $this->deviceService = $deviceService;
        $this->device = $device;
    }

    public function index()
    {
        $input = array_merge(['limit' => 25], request()->input());
        $sort = $input['sorting'] ?? ['sort_by' => 'name', 'sort' => 'asc'];

        $query = $this->filteredQuery($input);

        $monthStart = now()->startOfMonth()->format('Y-m-d H:i:s');
        $monthEnd = now()->endOfMonth()->format('Y-m-d H:i:s');

        $items = $query->clearOrdersBy()
            ->toPaginator($input['limit'], $sort['sort_by'], $sort['sort']);

        $deviceIds = $items->pluck('id')->toArray();

        $paidDeviceIds = \DB::table('orders')
            ->where('entity_type', 'device')
            ->whereIn('entity_id', $deviceIds)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $monthStart)
            ->where('paid_at', '<=', $monthEnd)
            ->pluck('entity_id')
            ->toArray();

        $section = $this->section;
        $userOptions = Request::ajax() ? collect() : $this->userFilterOptions();

        return View::make('admin::' . ucfirst($this->section) . '.' . (Request::ajax() ? 'table' : 'index'))
            ->with(compact('items', 'section', 'paidDeviceIds', 'userOptions'));
    }

    /**
     * Devices list query with every list filter applied (shared by the table and the
     * "activate all filtered" action).
     */
    private function filteredQuery(array $input)
    {
        $query = $this->user
            ->accessibleDevices()
            ->traccarJoin()
            ->select(['devices.*', 'traccar_devices.server_time', 'traccar_devices.time'])
            ->with(['users.client', 'traccar'])
            ->search($input['search_phrase'] ?? '');

        // Activated / inactivated filter (used by the dashboard cards): filter_active=1 or filter_active=0
        if (isset($input['filter_active']) && in_array((string) $input['filter_active'], ['0', '1'], true)) {
            $query->where('devices.active', (int) $input['filter_active']);
        }

        if (!empty($input['filter_plate'])) {
            $query->where('devices.plate_number', 'like', '%' . $input['filter_plate'] . '%');
        }

        if (!empty($input['filter_status'])) {
            // MotoTrack: 12 PM rule - expiration_date < $now means expired (see Device::expiredBefore())
            $now = \Tobuli\Entities\Device::expiredBefore();
            $in30 = \Tobuli\Entities\Device::expiredBefore(now()->addDays(30));

            switch ($input['filter_status']) {
                case 'active':
                    $query->where('devices.expiration_date', '!=', '0000-00-00 00:00:00')
                          ->where('devices.expiration_date', '!=', '0000-00-00')
                          ->whereNotNull('devices.expiration_date')
                          ->where('devices.expiration_date', '>=', $now);
                    break;
                case 'expired':
                    $query->where('devices.expiration_date', '!=', '0000-00-00 00:00:00')
                          ->where('devices.expiration_date', '!=', '0000-00-00')
                          ->whereNotNull('devices.expiration_date')
                          ->where('devices.expiration_date', '<', $now);
                    break;
                case 'expiring':
                    $query->where('devices.expiration_date', '!=', '0000-00-00 00:00:00')
                          ->where('devices.expiration_date', '!=', '0000-00-00')
                          ->whereNotNull('devices.expiration_date')
                          ->where('devices.expiration_date', '>=', $now)
                          ->where('devices.expiration_date', '<', $in30);
                    break;
                case 'unlimited':
                    $query->where(function ($q) {
                        $q->whereNull('devices.expiration_date')
                          ->orWhere('devices.expiration_date', '0000-00-00 00:00:00')
                          ->orWhere('devices.expiration_date', '0000-00-00');
                    });
                    break;
            }
        }

        // MotoTrack: live status, counted exactly like the dashboard cards (DashboardController::buildStatusData):
        // Inactive = active 0; Expired = active and isExpired(); Online / Offline only for active, NOT expired
        // devices, by Device::getLiveStatus() (blocked counts as offline).
        if (!empty($input['filter_live']) && in_array($input['filter_live'], ['online', 'offline', 'expired', 'inactive'], true)) {
            if ($input['filter_live'] === 'inactive') {
                $query->where('devices.active', 0);
            } else {
                $live = $input['filter_live'];
                $ids = $this->user->accessibleDevices()->where('devices.active', 1)->with(['traccar', 'sensors'])->get()
                    ->filter(function ($device) use ($live) {
                        if ($device->isExpired()) {
                            return $live === 'expired';
                        }
                        if ($live === 'expired') {
                            return false;
                        }
                        $status = $device->getLiveStatus();
                        $isOffline = $status === \Tobuli\Entities\Device::STATUS_OFFLINE || $status === \Tobuli\Entities\Device::STATUS_BLOCKED;

                        return $live === 'offline' ? $isOffline : !$isOffline;
                    })
                    ->pluck('id')->all();

                $query->whereIn('devices.id', $ids ?: [0]);
            }
        }

        if (!empty($input['filter_expiry_from'])) {
            $query->where('devices.expiration_date', '>=', $input['filter_expiry_from'] . ' 00:00:00');
        }

        if (!empty($input['filter_expiry_to'])) {
            $query->where('devices.expiration_date', '<=', $input['filter_expiry_to'] . ' 23:59:59');
        }

        // Filter by account (customer): every vehicle that account can see
        if (!empty($input['filter_user']) && ctype_digit((string) $input['filter_user'])) {
            $query->whereIn('devices.id', function ($q) use ($input) {
                $q->select('device_id')->from('user_device_pivot')->where('user_id', (int) $input['filter_user']);
            });
        }

        return $query;
    }

    /** Accounts for the "User" filter: every non-admin account that owns devices, with its device count. */
    private function userFilterOptions()
    {
        $counts = \DB::table('user_device_pivot')
            ->select('user_id', \DB::raw('COUNT(*) AS c'))
            ->groupBy('user_id')
            ->pluck('c', 'user_id');

        return \Tobuli\Entities\User::query()
            ->whereIn('id', $counts->keys()->all() ?: [0])
            ->where('group_id', '!=', 1)
            ->with('client')
            ->get()
            ->map(function ($u) use ($counts) {
                $name = $u->client ? trim(($u->client->first_name ?? '') . ' ' . ($u->client->last_name ?? '')) : '';
                $label = $name !== '' ? $name : ($u->email ?: $u->phone_number);

                return ['id' => $u->id, 'label' => $label . ' (' . $counts[$u->id] . ')'];
            })
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    public function create()
    {
        $managers = UserRepo::getOtherManagers(0)
            ->pluck('email', 'id')
            ->prepend('-- ' . trans('admin.select') . ' --', '0')
            ->all();

        return View::make('admin::' . ucfirst($this->section) . '.create')->with(compact('managers'));
    }

    public function destroy()
    {
        if (config('addon.object_delete_pass') && isAdmin() && request('password') != config('addon.object_delete_pass')) {
            return ['status' => 0, 'errors' => ['message' => trans('front.login_failed')]];
        }

        $ids = Request::input('ids');

        if (is_array($ids) && count($ids)) {
            foreach ($ids as $id) {
                $item = DeviceRepo::find($id);

                if (empty($item) || ( ! $this->user->can('remove', $item)))
                    continue;

                $this->deviceService->delete($item);
            }
        }

        return Response::json(['status' => 1]);
    }

    public function doDestroy()
    {
        $validator = Validator::make($this->data, [
            'id'     => 'required|array',
            'id.*'   => 'integer',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->messages());
        }

        return view('admin::Objects.destroy', ['ids' => $this->data['id']]);
    }

    public function setActiveMulti($active)
    {
        $this->data['active'] = (bool)$active;

        // "Activate all filtered": take every device matching the current list filters
        if (!empty($this->data['all_filtered'])) {
            $this->data['id'] = $this->filteredQuery($this->data)
                ->clearOrdersBy()
                ->select('devices.id')
                ->pluck('devices.id')
                ->all();
        }

        $validator = Validator::make($this->data, [
            'id'     => 'required|array',
            'id.*'   => 'integer',
            'active' => 'required|boolean',
            'expiration_date' => 'nullable|date_format:Y-m-d',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->messages());
        }

        $update = ['devices.active' => $this->data['active']];

        // Activation with a new expiry date: every selected device gets that date (end of day)
        if ($this->data['active'] && !empty($this->data['expiration_date'])) {
            $update['devices.expiration_date'] = $this->data['expiration_date'] . ' 23:59:59';
        }

        $this->user
            ->accessibleDevices()
            ->whereIn('id', $this->data['id'])
            ->clearOrdersBy()
            ->update($update);

        $devices = $this->user
            ->accessibleDevices()
            ->whereIn('id', $this->data['id'])
            ->with('users')
            ->get();

        foreach ($devices as $device) {
            event($device->active ? new DeviceEnabled($device) : new DeviceDisabled($device));
            // MotoTrack: no SMS when a device is deactivated; only activation tells the customer
            if ($this->data['active']) {
                $this->sendActivationSms($device, true);
            }
        }

        return Response::json(['status' => 1]);
    }

    public function restartTraccar()
    {
        $tracker = new Tracker();
        $tracker->actor($this->user)->restart();

        return redirect()->back();
    }

    public function import()
    {
        $collisionOptions = DeviceImporter::getCollisionOptions();

        return View::make('admin::' . ucfirst($this->section) . '.import')
            ->with(compact('collisionOptions'));
    }

    public function importSet()
    {
        $validator = Validator::make(request()->all(), ['file' => 'required']);

        if ($validator->fails())
            throw new ValidationException($validator->messages());

        $file = Request::file('file');

        if ( ! $file->isValid())
            return;

        $manager = new \Tobuli\Importers\Device\DeviceImportManager();
        $manager->import($file->getPathName(), request()->only(Importer::ON_COLLISION));

        return Response::json(['status' => 1]);
    }

    public function export()
    {
        $devices = $this->user->accessibleDevices();

        // MotoTrack: export only the vehicles the list shows - the same search and filters (plan status, expiry
        // dates, user, plate, activated) as the Devices table, through the same filteredQuery()
        $filterKeys = ['search_phrase', 'filter_active', 'filter_live', 'filter_plate', 'filter_status',
                       'filter_expiry_from', 'filter_expiry_to', 'filter_user'];
        $filters = array_filter(request()->only($filterKeys), function ($value) {
            return $value !== null && $value !== '';
        });

        if (count($filters)) {
            $filteredIds = $this->filteredQuery($filters)->select('devices.id')->toBase();
            $devices->whereIn('devices.id', $filteredIds);
        }

        $devicesCheck = clone $devices;

        if ($devicesCheck->count() === 0) {
            return Response::json(['status' => 1]);
        }

        /** @var \Tobuli\Entities\Device $firstDevice */
        $firstDevice = $devicesCheck->first();
        $fields = request()->get('fields', []);

        if (!$firstDevice)
            return Response::json(['status' => 0]);

        foreach ($fields as $index => $field) {
            if (!$this->user->can('view', $firstDevice, $field)) {
                unset($fields[$index]);
            }
        }

        $relations = $firstDevice->getRelationsForAttributes($fields);

        if (\count($relations)) {
            $devices->with($relations);
        }

        return (new ExportManager($devices->getQuery()))
            ->download($fields, request('format'));
    }

    public function exportModal()
    {
        return view('admin::' . ucfirst($this->section) . '.export', [
            'formats' => config('tobuli.exports.formats'),
            'fields'  => \Tobuli\Entities\Device::getFields()
        ]);
    }

    public function expiration(\Illuminate\Http\Request $request, $imei)
    {
        $validator = Validator::make($request->all(), [
            'expiration_date' => 'required|date',
        ]);

        if ($validator->fails()) {
            throw new ValidationException( $validator->messages() );
        }

        $device = $this->device->findWhere(['imei' => $imei]);

        if ( ! $device)
           throw new ResourseNotFoundException('global.device');

        $device->update(['expiration_date' => $request->input('expiration_date')]);

        return Response::json(['status' => 1]);
    }

    public function bulkDelete()
    {
        if ( ! $this->user->isAdmin())
            throw new AuthorizationException();

        $validator = Validator::make(request()->all(), ['file' => 'required']);

        if ($validator->fails())
            throw new ValidationException($validator->messages());

        $file = request()->file('file');

        if (is_null($file) || $file->getClientOriginalExtension() != 'csv')
            throw new ValidationException('Only CSV');

        $source = file_get_contents($file);
        $rows = str_getcsv($source, "\n");

        if (empty($rows)) {
            return null;
        }
        $headers = array_shift($rows);
        $imeis = $rows;

        $errors_count = 0;
        $content = trans('admin.logs') . " <br>";

        if (is_array($imeis) && count($imeis)) {
            foreach ($imeis as $imei) {
                $device = DeviceRepo::whereImei($imei);

                if (empty($device)) {
                    $content .= trans('validation.attributes.imei') . "($imei) ". trans('global.not_found') ."<br>";
                    $errors_count++;
                    continue;
                }

                if ($this->removeDevice($device) == false) {
                    $content .= trans('global.device') . "($imei) " . trans('global.failed') . "<br>";
                    $errors_count++;
                }
            }
        }

        $content .= "<br>" . trans('global.successful') . " " . lcfirst(trans('global.count')) . ": " . (count($imeis) - $errors_count);
        $content .= "<br>" . trans('global.failed') . " " . lcfirst(trans('global.count')) . ":  $errors_count";

        return Response::json([
            'status'  => 0,
            'content' => $content,
            'trigger' => 'bulk_delete_object',
        ]);
    }

    public function bulkDeleteModal()
    {
        return view('admin::' . ucfirst($this->section) . '.bulk_delete');
    }

    public function deactivateModal()
    {
        $id = request('id');
        return view('admin::Objects.deactivate', ['id' => $id]);
    }

    public function paymentModal($id)
    {
        if (! $this->user->isAdmin()) {
            abort(403);   // MotoTrack: payments from the portal are admin only
        }

        $device = Device::find($id);

        if (!$device || !$this->user->can('edit', $device)) {
            return Response::json(['status' => 0, 'errors' => ['message' => 'Unauthorized']]);
        }

        $plans = DevicePlan::active()->forDevice($device)->orderBy('price')->get();

        return view('admin::Objects.admin_payment', compact('device', 'plans'));
    }

    public function paymentStore(\Illuminate\Http\Request $request, $id)
    {
        if (! $this->user->isAdmin()) {
            abort(403);   // MotoTrack: payments from the portal are admin only
        }

        $device = Device::find($id);

        if (!$device || !$this->user->can('edit', $device)) {
            return Response::json(['status' => 0, 'errors' => ['message' => 'Unauthorized']]);
        }

        $validator = Validator::make($request->all(), [
            'plan_id'      => 'required_without:custom_price|exists:device_plans,id',
            'custom_price' => 'required_without:plan_id|numeric|min:0',
            'gateway'      => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'errors' => $validator->errors()]);
        }

        $planId = $request->input('plan_id');
        $plan = $planId ? DevicePlan::find($planId) : null;
        $price = $plan ? $plan->price : $request->input('custom_price', 0);

        $order = Order::create([
            'user_id'     => $this->user->id,
            'plan_id'     => $planId,
            'plan_type'   => 'device_plan',
            'price'       => $price,
            'entity_id'   => $device->id,
            'entity_type' => 'device',
            'paid_at'     => Carbon::now()->format('Y-m-d H:i:s'),
        ]);

        $gatewayId = 'ADMIN-' . $order->id . '-' . uniqid();

        $subscription = Subscription::create([
            'user_id'    => $this->user->id,
            'gateway'    => 'admin',
            'gateway_id' => $gatewayId,
            'order_id'   => $order->id,
        ]);

        $subscription->activateEntity();

        $this->sendPaymentSms($subscription, $gatewayId);

        return Response::json(['status' => 1, 'message' => 'Payment recorded successfully']);
    }

    public function bulkPaymentModal()
    {
        if (! $this->user->isAdmin()) {
            abort(403);   // MotoTrack: payments from the portal are admin only
        }

        $ids = array_values(array_filter((array) request('id')));

        if (empty($ids)) {
            return view('admin::Objects.admin_bulk_payment', [
                'devices' => collect(),
                'plans' => collect(),
            ]);
        }

        $devices = $this->user
            ->accessibleDevices()
            ->whereIn('id', $ids)
            ->get();

        if ($devices->isEmpty()) {
            abort(403);
        }

        $plans = DevicePlan::active()->orderBy('price')->get();

        return view('admin::Objects.admin_bulk_payment', compact('devices', 'plans'));
    }

    public function bulkPaymentStore(\Illuminate\Http\Request $request)
    {
        if (! $this->user->isAdmin()) {
            abort(403);   // MotoTrack: payments from the portal are admin only
        }

        $validator = Validator::make($request->all(), [
            'id'      => 'required|array|min:1',
            'id.*'    => 'integer',
            'plan_id' => 'required|exists:device_plans,id',
            'months'  => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'errors' => $validator->errors()]);
        }

        $ids = array_values(array_filter($request->input('id')));
        $plan = DevicePlan::find($request->input('plan_id'));
        $months = (int) $request->input('months');

        $devices = $this->user
            ->accessibleDevices()
            ->whereIn('id', $ids)
            ->with('users')
            ->get();

        if ($devices->isEmpty()) {
            return Response::json(['status' => 0, 'errors' => ['message' => 'Unauthorized']]);
        }

        $totalAmount = 0;

        foreach ($devices as $device) {
            $amount = round((float) $plan->price * $months, 2);
            $totalAmount += $amount;

            $order = Order::create([
                'user_id'     => $this->user->id,
                'plan_id'     => $plan->id,
                'plan_type'   => 'device_plan',
                'price'       => $amount,
                'entity_id'   => $device->id,
                'entity_type' => 'device',
                'paid_at'     => Carbon::now()->format('Y-m-d H:i:s'),
            ]);

            $gatewayId = 'ADMIN-' . $order->id . '-' . uniqid();

            $subscription = Subscription::create([
                'user_id'    => $this->user->id,
                'gateway'    => 'admin',
                'gateway_id' => $gatewayId,
                'order_id'   => $order->id,
            ]);

            $this->activateSubscriptionMonths($subscription, $plan, $months);
            $this->sendActivationSms($device, true);
        }

        $this->sendBulkPaymentSms($devices, $plan, $months, round($totalAmount, 2));

        return Response::json(['status' => 1, 'message' => 'Bulk payment recorded successfully']);
    }

    private function activateSubscriptionMonths($subscription, $plan, $months)
    {
        $entity = $subscription->order->entity;

        if (!$entity) {
            throw new ResourseNotFoundException(trans('global.' . $subscription->order->plan_type));
        }

        if (!$entity->isExpiredWithoutExtra() && $entity->plan_id == $plan->id) {
            $startDate = Carbon::parse($entity->expiration_date);
        } else {
            $startDate = Carbon::now();
        }

        switch ($plan->duration_type) {
            case 'days':
                $startDate->addDays($plan->duration_value * $months);
                break;
            case 'months':
                $startDate->addMonths($plan->duration_value * $months);
                break;
            case 'years':
                $startDate->addYears($plan->duration_value * $months);
                break;
        }

        $expirationDate = $startDate->toDateTimeString();

        $entity->activate($plan, $expirationDate);

        $subscription->update([
            'active'          => true,
            'expiration_date' => $expirationDate,
        ]);

        $subscription->order->update([
            'paid_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function sendPaymentSms($subscription, $txnId)
    {
        try {
            $user = $subscription->user;
            $order = $subscription->order;
            $plan = $order->plan;
            $planName = $plan ? $plan->title : 'Plan';
            $amount = $order->price;

            $body = "Payment successful!\n"
                . "Plan: {$planName}\n"
                . "Amount: {$amount}\n"
                . "Transaction ID: {$txnId}\n"
                . "Thank you for your payment.";

            $pushUsers = \Tobuli\Helpers\SMS\CustomerSmsRecipients::customersForDevice(optional($order)->entity);
            if ($pushUsers->isEmpty() && $user) {
                $pushUsers = collect([$user]);
            }

            foreach ($pushUsers as $pushUser) {
                try {
                    if (\Cache::add('payment_push_sent_' . $txnId . '_' . $pushUser->id, 1, now()->addDays(7))) {
                        app(\Tobuli\Services\FcmService::class)->send($pushUser, 'Payment Confirmed', $body, [
                            'type'           => 'bill_payment',
                            'transaction_id' => (string) $txnId,
                        ]);
                    }
                } catch (\Throwable $e) {
                    \Log::warning('ObjectsController: payment push failed', ['user_id' => $pushUser->id, 'error' => $e->getMessage()]);
                }
            }

            if (!$user || empty($user->phone_number)) {
                return;
            }

            $smsConfig = settings('sms_gateway');
            if (! $smsConfig || ! $smsConfig['enabled'] || ! $smsConfig['request_method']) {
                return;
            }

            $smsManager = new \Tobuli\Helpers\SMS\SMSGatewayManager();
            $sender = $smsManager->loadSender($this->user, $smsConfig);
            $sender->send($user->phone_number, $body);
        } catch (\Exception $e) {
            \Log::error('ObjectsController: SMS send failed', [
                'error' => $e->getMessage(),
                'subscription_id' => $subscription->id ?? null,
            ]);
        }
    }

    private function sendBulkPaymentSms($devices, $plan, $months, $totalAmount)
    {
        try {
            $user = $this->user;

            $body = "Bulk payment successful!\n"
                . "Plan: {$plan->title} ({$months} month(s))\n"
                . "Devices: {$devices->count()}\n"
                . "Total Amount: {$totalAmount}\n"
                . "Thank you for your payment.";

            // MotoTrack: send FCM payment confirmation to each customer whose device(s) were renewed
            $byCustomer = [];
            foreach ($devices as $device) {
                foreach (\Tobuli\Helpers\SMS\CustomerSmsRecipients::customersForDevice($device) as $customer) {
                    $byCustomer[$customer->id]['user'] = $customer;
                    $byCustomer[$customer->id]['count'] = ($byCustomer[$customer->id]['count'] ?? 0) + 1;
                }
            }
            foreach ($byCustomer as $entry) {
                $customer = $entry['user'];
                $cnt = $entry['count'];
                $pushBody = "Payment successful!\n"
                    . "Plan: {$plan->title} ({$months} month(s))\n"
                    . ($cnt > 1 ? "Vehicles renewed: {$cnt}\n" : '')
                    . "Thank you for your payment.";
                try {
                    app(\Tobuli\Services\FcmService::class)->send($customer, 'Payment Confirmed', $pushBody, [
                        'type' => 'bill_payment',
                    ]);
                } catch (\Throwable $e) {
                    \Log::warning('ObjectsController: bulk payment push failed', ['user_id' => $customer->id, 'error' => $e->getMessage()]);
                }
            }

            if (!$user || empty($user->phone_number)) {
                return;
            }

            $smsConfig = settings('sms_gateway');
            if (! $smsConfig || ! $smsConfig['enabled'] || ! $smsConfig['request_method']) {
                return;
            }

            $smsManager = new \Tobuli\Helpers\SMS\SMSGatewayManager();
            $sender = $smsManager->loadSender($this->user, $smsConfig);
            $sender->send($user->phone_number, $body);
        } catch (\Exception $e) {
            \Log::error('ObjectsController: Bulk SMS send failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function removeDevice($device)
    {
        try {
            $this->deviceService->delete($device);
        } catch (\Exception $e) {
            return false;
        }

        return true;
    }

    private function sendActivationSms($device, $active)
    {
        try {
            $deviceUser = $device->users->first();
            if (! $deviceUser || empty($deviceUser->phone_number)) {
                return;
            }

            $status = $active ? 'activated' : 'deactivated';
            $body = "Device {$device->name} has been {$status} by the system.\n"
                . "Thank you for using our service.";

            $smsConfig = settings('sms_gateway');
            if (! $smsConfig || ! $smsConfig['enabled'] || ! $smsConfig['request_method']) {
                return;
            }

            $smsManager = new \Tobuli\Helpers\SMS\SMSGatewayManager();
            $sender = $smsManager->loadSender($this->user, $smsConfig);
            $sender->send($deviceUser->phone_number, $body);
        } catch (\Exception $e) {
            \Log::error('ObjectsController: Activation SMS failed', [
                'device_id' => $device->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * MotoTrack: "QR code & live link" action of the Devices list. A modal with the vehicle's public live tracking link
     * (the portal's own /sharing/{hash} page), its QR code (downloadable) and a Copy button.
     *
     * Each vehicle gets one permanent link, made the first time and reused after that, so a printed QR code keeps
     * working. It is a normal sharing link owned by the vehicle's customer: it can be stopped from Sharing like any other.
     */
    public function liveLinkModal($id)
    {
        $device = Device::find($id);

        if (!$device || !$this->user->can('view', $device)) {
            return Response::json(['status' => 0, 'errors' => ['message' => 'Unauthorized']]);
        }

        $error = null;
        $url = null;
        $qrImage = null;

        try {
            $share = $this->liveLinkShare($device);

            if ($share) {
                $url = $share->link;
                $qrImage = 'data:image/png;base64,' . base64_encode($this->qrPng($url));
            } else {
                $error = 'This device has no user yet. Assign it to a customer first, then make the link.';
            }
        } catch (\Throwable $e) {
            \Log::error('Device live link error: ' . $e->getMessage());
            $error = 'The live tracking link could not be made. Please try again.';
        }

        $fileName = \Illuminate\Support\Str::slug($device->plate_number ?: $device->name ?: 'device') . '-live-tracking-qr.png';

        return view('admin::Objects.live_link', compact('device', 'url', 'qrImage', 'error', 'fileName'));
    }

    const LIVE_LINK_SHARE_NAME = 'QR live tracking';

    /** The vehicle's permanent live link: the one made before, or a new one. Null when no user has the vehicle. */
    protected function liveLinkShare(Device $device)
    {
        $existing = \Tobuli\Entities\Sharing::where('name', self::LIVE_LINK_SHARE_NAME)
            ->where('active', 1)
            ->whereNull('expiration_date')
            ->whereIn('id', function ($query) use ($device) {
                $query->select('sharing_id')
                    ->from('sharing_device_pivot')
                    ->where('device_id', $device->id)
                    ->where('active', 1)
                    ->whereNull('expiration_date');
            })
            ->orderBy('id')
            ->get()
            ->first(function ($share) use ($device) {
                // the sharing page only shows a vehicle its owner still has
                return \Illuminate\Support\Facades\DB::table('user_device_pivot')
                    ->where('device_id', $device->id)
                    ->where('user_id', $share->user_id)
                    ->exists();
            });

        if ($existing) {
            return $existing;
        }

        $ownerId = $this->liveLinkOwnerId($device);

        if (!$ownerId) {
            return null;
        }

        $service = app(\Tobuli\Services\SharingService::class);

        $share = $service->create($ownerId, [
            'name'            => self::LIVE_LINK_SHARE_NAME,
            'expiration_date' => null, // permanent: a printed QR code must keep working
        ]);

        $service->syncDevices($share, [$device]);

        return $share;
    }

    /** The user the link belongs to: the vehicle's customer (a normal user) if it has one, else any user that has it. */
    protected function liveLinkOwnerId(Device $device)
    {
        $userIds = \Illuminate\Support\Facades\DB::table('user_device_pivot')
            ->where('device_id', $device->id)
            ->pluck('user_id')
            ->all();

        if (!$userIds) {
            return null;
        }

        $customerId = \Illuminate\Support\Facades\DB::table('users')
            ->whereIn('id', $userIds)
            ->where('group_id', 2)
            ->orderBy('id')
            ->value('id');

        return $customerId ?: min($userIds);
    }

    /** QR code picture (PNG) of a link, made with the bacon/bacon-qr-code library that is already installed. */
    protected function qrPng(string $text): string
    {
        $renderer = new \BaconQrCode\Renderer\Image\Png();
        $renderer->setWidth(360);
        $renderer->setHeight(360);
        $renderer->setMargin(1);

        $writer = new \BaconQrCode\Writer($renderer);

        // medium error correction: still scans when printed small or slightly damaged
        return $writer->writeString($text, \BaconQrCode\Encoder\Encoder::DEFAULT_BYTE_MODE_ECODING,
            \BaconQrCode\Common\ErrorCorrectionLevel::M);
    }
}
