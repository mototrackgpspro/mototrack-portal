<?php

namespace App\ErpApi\Http;

use App\ErpApi\Models\ErpClient;
use App\ErpApi\Support\ErpSafe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tobuli\Entities\Event;
use Tobuli\Entities\User;

/**
 * Admin portal page "API Clients": create and manage the credentials of the ERP API.
 */
class ErpClientsAdminController
{
    public function index()
    {
        $clients = ErpClient::with('user.client')->orderByDesc('id')->get();

        $deviceCounts = [];
        foreach ($clients as $c) {
            $deviceCounts[$c->id] = $c->user ? $c->user->devices()->count() : 0;
        }

        $accounts = User::query()
            ->where('group_id', '!=', 1)          // the admin sees every device: never give that to an ERP
            ->with('client')
            ->withCount('devices')
            ->orderBy('email')
            ->get()
            ->map(function ($u) {
                $name = $u->client ? trim(($u->client->first_name ?? '') . ' ' . ($u->client->last_name ?? '')) : '';

                return [
                    'id'      => $u->id,
                    'label'   => ($name !== '' ? $name : ($u->email ?: $u->phone_number)) . ' (' . $u->devices_count . ' devices)'
                        . ($u->phone_number ? ' - ' . $u->phone_number : ''),
                    'devices' => $u->devices_count,
                ];
            });

        return View::make('Admin.ErpClients.index')->with([
            'clients'      => $clients,
            'deviceCounts' => $deviceCounts,
            'accounts'     => $accounts,
            'baseUrl'      => rtrim(url('/'), '/') . '/erp-api/v1',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'    => 'required|string|max:100',
            'user_id' => 'required|integer',
            'webhook' => 'nullable|url|starts_with:https://|max:500',
            'rate'    => 'nullable|integer|min:10|max:2000',
        ]);

        $user = User::where('id', $data['user_id'])->where('group_id', '!=', 1)->first();

        if (!$user) {
            return back()->withInput()->with('error', 'Choose a customer account.');
        }

        if (!empty($data['webhook']) && ($problem = ErpSafe::webhookProblem($data['webhook']))) {
            return back()->withInput()->with('error', $problem);
        }

        $secret  = Str::random(40);
        $hasHook = !empty($data['webhook']);

        $client = ErpClient::create([
            'name'               => $data['name'],
            'user_id'            => $user->id,
            'client_id'          => 'erp_' . Str::lower(Str::random(16)),
            'client_secret_hash' => Hash::make($secret),
            'webhook_url'        => $hasHook ? $data['webhook'] : null,
            'webhook_secret'     => $hasHook ? Str::random(40) : null,
            'last_event_id'      => (int)Event::max('id'),   // only new alerts are sent
            'rate_limit_per_min' => (int)($data['rate'] ?? 120),
            'active'             => true,
        ]);

        return redirect()->route('admin.erp_clients.index')->with('erp_new', [
            'title'          => 'API client created',
            'name'           => $client->name,
            'client_id'      => $client->client_id,
            'client_secret'  => $secret,
            'webhook_secret' => $client->webhook_secret,
        ]);
    }

    public function secret($id)
    {
        $client = ErpClient::findOrFail($id);

        $secret = Str::random(40);
        $client->client_secret_hash = Hash::make($secret);
        $client->save();
        $client->tokens()->update(['revoked_at' => date('Y-m-d H:i:s')]);

        return redirect()->route('admin.erp_clients.index')->with('erp_new', [
            'title'         => 'New secret created (the old secret and all tokens stopped working)',
            'name'          => $client->name,
            'client_id'     => $client->client_id,
            'client_secret' => $secret,
        ]);
    }

    public function toggle($id)
    {
        $client = ErpClient::findOrFail($id);

        $client->active = !$client->active;
        $client->save();

        if (!$client->active) {
            $client->tokens()->update(['revoked_at' => date('Y-m-d H:i:s')]);
        }

        return redirect()->route('admin.erp_clients.index')
            ->with('success', e($client->name) . ($client->active ? ' is enabled.' : ' is disabled. Its tokens stopped working.'));
    }

    public function webhook(Request $request, $id)
    {
        $client = ErpClient::findOrFail($id);

        $data = $request->validate([
            'webhook' => 'nullable|url|starts_with:https://|max:500',
            'rate'    => 'nullable|integer|min:10|max:2000',
        ]);

        if (!empty($data['webhook']) && ($problem = ErpSafe::webhookProblem($data['webhook']))) {
            return back()->withInput()->with('error', $problem);
        }

        $client->webhook_url = !empty($data['webhook']) ? $data['webhook'] : null;

        if ($client->webhook_url) {
            $client->webhook_secret = $client->webhook_secret ?: Str::random(40);
        } else {
            $client->webhook_secret = null;
        }

        if (!empty($data['rate'])) {
            $client->rate_limit_per_min = (int)$data['rate'];
        }

        $client->last_event_id = (int)Event::max('id');
        $client->save();

        return redirect()->route('admin.erp_clients.index')->with('success', 'Saved.');
    }

    public function destroy($id)
    {
        $client = ErpClient::findOrFail($id);

        $client->tokens()->delete();
        $client->delete();

        return redirect()->route('admin.erp_clients.index')->with('success', 'API client deleted.');
    }
}
