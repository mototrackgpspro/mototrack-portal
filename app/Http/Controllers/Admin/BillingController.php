<?php namespace App\Http\Controllers\Admin;


use Collective\Html\FormFacade as Form;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config as LaravelConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\Payments\Payments;
use Tobuli\Helpers\Payments\PaymentOptions;
use Tobuli\Helpers\Templates\Builders\BillingPlanTemplate;
use Tobuli\Repositories\BillingPlan\BillingPlanRepositoryInterface as BillingPlan;
use Tobuli\Repositories\Timezone\TimezoneRepositoryInterface as Timezone;
use Tobuli\Services\PermissionService;
use Tobuli\Validation\AdminBillingPlanFormValidator;


class BillingController extends BaseController
{
    private $payment_types = [
        'paypal' => 'Paypal',
        'stripe' => 'Stripe'
    ];

    private $permissionService;

    public function __construct(PermissionService $permissionService)
    {
        parent::__construct();

        $this->permissionService = $permissionService;
    }

    public function index(BillingPlan $billingPlanRepo, Timezone $timezoneRepo) {
        $items = $billingPlanRepo->getWhere([], 'objects', 'asc');

        $settings = settings('main_settings');

        $timezones = $timezoneRepo->order()->pluck('title', 'id')->all();
        $payment_types = $this->payment_types;
        $grouped_permissions = $this->permissionService->group(
            $this->permissionService->getByManagerRole()
        );

        $dst_types = getDSTTypes();
        $months = getMonths();
        $weekdays = getWeekdays();
        $week_pos = getWeekPositions();
        $week_start_days = getWeekStartDays();
        $dst_countries = getDSTCountries();

        return view('admin::Billing.' . (Request::ajax() ? 'table' : 'index'))
            ->with(compact('items', 'timezones', 'settings',
                'payment_types', 'grouped_permissions', 'dst_types', 'months',
                'weekdays', 'week_pos', 'week_start_days', 'dst_countries'));
    }

    public function create() {
        $duration_types = [
            'days' => trans('front.days'),
            'months' => trans('front.months'),
            'years' => trans('front.years'),
        ];

        $grouped_permissions = $this->permissionService->group(
            $this->permissionService->getByManagerRole()
        );
        $permission_values = $this->permissionService->getByManagerRole();
        $replacers = $this->getReplacers(new \Tobuli\Entities\BillingPlan());

        return view('admin::Billing.create')->with(compact('replacers', 'duration_types', 'grouped_permissions', 'permission_values'));
    }

    public function planStore(BillingPlan $billingPlanRepo, AdminBillingPlanFormValidator $adminBillingPlanFormValidator) {
        $input = Request::all();
        $permissions = LaravelConfig::get('permissions.list');

        $adminBillingPlanFormValidator->validate('create', $input);

        beginTransaction();
        try {

            $plan = $billingPlanRepo->create($input);

            if (array_key_exists('perms', $input)) {
                foreach ($permissions as $key => $val) {
                    if ( ! array_key_exists($key, $input['perms']))
                        continue;

                    DB::table('billing_plan_permissions')->insert([
                        'plan_id' => $plan->id,
                        'name' => $key,
                        'view' => $val['view'] && (Arr::get($input['perms'][$key], 'view') || Arr::get($input['perms'][$key], 'edit') || Arr::get($input['perms'][$key], 'remove')) ? 1 : 0,
                        'edit' => $val['edit'] && Arr::get($input['perms'][$key], 'edit') ? 1 : 0,
                        'remove' => $val['remove'] && Arr::get($input['perms'][$key], 'remove') ? 1 : 0
                    ]);
                }
            }

        } catch (\Exception $e) {
            rollbackTransaction();
            throw new ValidationException(['id' => trans('global.unexpected_db_error')]);
        }
        commitTransaction();

        return response()->json(['status' => 1]);
    }

    public function edit($id, BillingPlan $billingPlanRepo) {
        $item = $billingPlanRepo->find($id);
        if (empty($item))
            return modalError(dontExist('validation.attributes.plan'));

        $duration_types = [
            'days' => trans('front.days'),
            'months' => trans('front.months'),
            'years' => trans('front.years'),
        ];

        $grouped_permissions = $this->permissionService->group(
            $this->permissionService->getByManagerRole()
        );
        $permission_values = $item->getPermissions();
        $replacers = $this->getReplacers($item);

        return view('admin::Billing.edit')->with(compact('item', 'replacers', 'duration_types', 'grouped_permissions', 'permission_values'));
    }

    public function update(BillingPlan $billingPlanRepo, AdminBillingPlanFormValidator $adminBillingPlanFormValidator) {
        $input = Request::all();
        $permissions = LaravelConfig::get('permissions.list');

        $adminBillingPlanFormValidator->validate('create', $input);

        beginTransaction();
        try {
            $billingPlanRepo->update($input['id'], $input);

            DB::table('billing_plan_permissions')->where('plan_id', '=', $input['id'])->delete();
            if (array_key_exists('perms', $input)) {
                foreach ($permissions as $key => $val) {
                    if ( ! array_key_exists($key, $input['perms']))
                        continue;

                    DB::table('billing_plan_permissions')->insert([
                        'plan_id' => $input['id'],
                        'name' => $key,
                        'view' => $val['view'] && (Arr::get($input['perms'][$key], 'view') || Arr::get($input['perms'][$key], 'edit') || Arr::get($input['perms'][$key], 'remove')) ? 1 : 0,
                        'edit' => $val['edit'] && Arr::get($input['perms'][$key], 'edit') ? 1 : 0,
                        'remove' => $val['remove'] && Arr::get($input['perms'][$key], 'remove') ? 1 : 0
                    ]);
                }
            }

        } catch (\Exception $e) {
            rollbackTransaction();
            throw new ValidationException(['id' => trans('global.unexpected_db_error')]);
        }
        commitTransaction();


        return response()->json(['status' => 1]);
    }

    public function plans(BillingPlan $billingPlanRepo) {
        $items = $billingPlanRepo->getWhere([], 'objects', 'asc');

        return view('admin::Billing.table')->with(compact('items'));
    }

    public function billingPlansForm(BillingPlan $billingPlanRepo) {
        $items = $billingPlanRepo->all()->pluck('title', 'id')->all();

        return Form::select('default_billing_plan', $items, settings('main_settings.default_billing_plan'), ['class' => 'form-control']);
    }

    public function destroy(BillingPlan $billingPlanRepo) {
        $input = Request::all();
        if (!isset($input['id']))
            return response()->json(['status' => 0]);

        $ids = $input['id'];

        $settings = settings('main_settings');
        if (settings('main_settings.enable_plans')) {
            foreach ($ids as $key => $val) {
                if ($settings['default_billing_plan'] == $val) {
                    unset($ids[$key]);
                    break;
                }
            }
        }

        $billingPlanRepo->deleteWhereIn($ids);

        return response()->json(['status' => 1]);
    }

    public function gateways()
    {
        $visible = [];
        foreach (config('payments') as $payment => $config) {
            if ( ! $config['visible'])
                continue;

            $visible[] = $payment;
        }

        $plans = [];
        foreach (\Tobuli\Entities\BillingPlan::all() as $plan) {
            $plans[$plan->id] = [
                'title'        => $plan->title,
                'braintree_id' => settings('payments.braintree.plans.' . $plan->id),
            ];
        }

        try {
            $braintree_plan_ids = (new Payments('braintree'))->getPlanIds();
        } catch (\Exception $e) {
            $braintree_plan_ids = [];
        }

        // DGePay, bKash and Nagad have no box of their own in the list below: they are in the MotoTrack box at the top
        $switches = [];
        $saved    = [];
        foreach (array_keys(PaymentOptions::METHODS) as $gateway) {
            $switches[$gateway] = PaymentOptions::isSwitchedOn($gateway);
            $saved[$gateway]    = (array) settings('payments.' . $gateway);
        }

        return view('admin::Billing.gateways')->with([
            'gateways'           => Arr::except(Arr::only((array) settings('payments.gateways'), $visible), array_keys(PaymentOptions::METHODS)),
            'plans'              => $plans,
            'braintree_plan_ids' => $braintree_plan_ids,
            'methods'            => PaymentOptions::METHODS,
            'readyMethods'       => PaymentOptions::READY,
            'credentials'        => PaymentOptions::CREDENTIALS,
            'switches'           => $switches,
            'savedKeys'          => $saved,
            'defaultGateway'     => settings('payments.default_gateway') ?: '',
        ]);
    }

    /**
     * MotoTrack box: DGePay, bKash and Nagad on / off, their merchant keys and the default payment method (shown first
     * and already chosen). The apps read the methods that are on and built from GET /api/app-settings.
     */
    public function paymentOptionsStore(\Illuminate\Http\Request $request)
    {
        $default = (string) $request->input('default_gateway', '');
        if ($default !== '' && !in_array($default, PaymentOptions::READY, true)) {
            return Redirect::route('admin.billing.gateways')->withBillingErrors(['default_gateway' => 'This payment method is not available yet']);
        }

        foreach (array_keys(PaymentOptions::METHODS) as $gateway) {
            settings('payments.gateways.' . $gateway, $request->input($gateway . '_active') ? 1 : 0);
        }

        // Merchant keys: an empty secret field keeps the saved value (secrets are never shown again)
        foreach (PaymentOptions::CREDENTIALS as $gateway => $fields) {
            $values = (array) settings('payments.' . $gateway);
            $input  = (array) $request->input($gateway, []);
            foreach ($fields as $name => $field) {
                $value = trim((string) ($input[$name] ?? ''));
                if ($field['secret'] && $value === '') {
                    continue;
                }
                $values[$name] = $field['secret'] ? PaymentOptions::protect($value) : $value;
            }
            $values['environment'] = ($input['environment'] ?? '') === 'live' ? 'live' : 'sandbox';
            settings('payments.' . $gateway, $values);
        }

        settings('payments.default_gateway', $default);

        return Redirect::route('admin.billing.gateways')->withBillingSuccess(trans('front.successfully_saved'));
    }

    public function gatewayConfigStore(\Illuminate\Http\Request $request, $gateway)
    {
        try {
            $validator = 'CustomFacades\Validators\\' . ucfirst(Str::camel($gateway)) . 'ConfigFormValidator';
            $validator::validate('update', $request->except('_token', 'active'));

            (new Payments($gateway))->storeConfig($request, $gateway);
        } catch (ValidationException $e) {
            return Redirect::route('admin.billing.gateways')->withInput()->withBillingErrors($e->getErrors());
        } catch (\Exception $e) {
            return Redirect::route('admin.billing.gateways')->withInput()->withBillingErrors(['id' => $e->getMessage()]);
        }

        return Redirect::back()->withBillingSuccess(trans('front.successfully_saved'));
    }

    private function getReplacers(\Tobuli\Entities\BillingPlan $item): array
    {
        return (new BillingPlanTemplate())->getPlaceholders($item);
    }
}
