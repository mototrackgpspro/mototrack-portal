<?php

namespace App\ErpApi\Console;

use App\ErpApi\Models\ErpClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tobuli\Entities\Event;
use Tobuli\Entities\User;

/**
 *  php artisan erp:client create --user=ID --name="Turbomill ERP" [--webhook=https://...]
 *  php artisan erp:client list
 *  php artisan erp:client secret --id=CLIENT_ID      (new secret, old one stops working)
 *  php artisan erp:client webhook --id=CLIENT_ID --webhook=https://...
 *  php artisan erp:client disable --id=CLIENT_ID | enable --id=CLIENT_ID
 */
class ErpClientCommand extends Command
{
    protected $signature = 'erp:client {action : create|list|secret|webhook|disable|enable}
                            {--user= : MotoTrack user id whose devices the ERP may see}
                            {--name= : name of the client}
                            {--id= : client_id}
                            {--webhook= : https URL that receives the alerts}
                            {--rate=120 : requests per minute}';

    protected $description = 'Manage ERP API clients (credentials for /erp-api/v1)';

    public function handle()
    {
        switch ($this->argument('action')) {
            case 'create':  return $this->doCreate();
            case 'list':    return $this->doList();
            case 'secret':  return $this->doSecret();
            case 'webhook': return $this->doWebhook();
            case 'disable': return $this->doToggle(false);
            case 'enable':  return $this->doToggle(true);
        }

        $this->error('Unknown action. Use: create, list, secret, webhook, disable, enable.');

        return 1;
    }

    private function doCreate()
    {
        $user = User::find((int)$this->option('user'));

        if (!$user) {
            $this->error('--user must be the id of a MotoTrack user (the account that owns the ERP trucks).');
            return 1;
        }

        if (!$this->checkWebhook($this->option('webhook'))) {
            return 1;
        }

        $secret = Str::random(40);

        $client = ErpClient::create([
            'name'               => $this->option('name') ?: 'ERP',
            'user_id'            => $user->id,
            'client_id'          => 'erp_' . Str::lower(Str::random(16)),
            'client_secret_hash' => Hash::make($secret),
            'webhook_url'        => $this->option('webhook') ?: null,
            'webhook_secret'     => $this->option('webhook') ? Str::random(40) : null,
            // alerts that already exist are not sent: only new ones
            'last_event_id'      => (int)Event::max('id'),
            'rate_limit_per_min' => max(1, (int)$this->option('rate')),
            'active'             => true,
        ]);

        $this->info('ERP API client created for user #' . $user->id . ' (' . ($user->email ?: $user->phone_number) . ')');
        $this->line('  client_id     : ' . $client->client_id);
        $this->line('  client_secret : ' . $secret . '    <- shown only now, keep it safe');
        if ($client->webhook_url) {
            $this->line('  webhook_url   : ' . $client->webhook_url);
            $this->line('  webhook_secret: ' . $client->webhook_secret . '    (signs every alert, header X-Signature)');
        }
        $this->line('  devices       : ' . $user->devices()->count());

        return 0;
    }

    private function doList()
    {
        $rows = ErpClient::with('user')->orderBy('id')->get()->map(function ($c) {
            return [$c->id, $c->client_id, $c->name, $c->user_id, $c->user ? $c->user->devices()->count() : 0,
                $c->webhook_url ?: '-', $c->rate_limit_per_min, $c->active ? 'yes' : 'NO'];
        });

        $this->table(['#', 'client_id', 'name', 'user', 'devices', 'webhook', 'rate/min', 'active'], $rows);

        return 0;
    }

    private function doFind(): ?ErpClient
    {
        $c = ErpClient::where('client_id', $this->option('id'))->first();

        if (!$c) {
            $this->error('Client not found. Use --id=<client_id> (see: erp:client list).');
        }

        return $c;
    }

    private function doSecret()
    {
        if (!$c = $this->doFind()) {
            return 1;
        }

        $secret = Str::random(40);
        $c->client_secret_hash = Hash::make($secret);
        $c->save();
        $c->tokens()->update(['revoked_at' => date('Y-m-d H:i:s')]);

        $this->info('New secret for ' . $c->client_id . ' (old secret and all tokens stopped working):');
        $this->line('  client_secret : ' . $secret);

        return 0;
    }

    private function doWebhook()
    {
        if (!$c = $this->doFind()) {
            return 1;
        }

        $url = $this->option('webhook');

        if ($url && !$this->checkWebhook($url)) {
            return 1;
        }

        $c->webhook_url    = $url ?: null;
        $c->webhook_secret = $url ? ($c->webhook_secret ?: Str::random(40)) : null;
        $c->last_event_id  = (int)Event::max('id');
        $c->save();

        $this->info($url ? "Webhook set. webhook_secret: {$c->webhook_secret}" : 'Webhook removed.');

        return 0;
    }

    private function doToggle(bool $on)
    {
        if (!$c = $this->doFind()) {
            return 1;
        }

        $c->active = $on;
        $c->save();

        if (!$on) {
            $c->tokens()->update(['revoked_at' => date('Y-m-d H:i:s')]);
        }

        $this->info($c->client_id . ($on ? ' enabled' : ' disabled'));

        return 0;
    }

    private function checkWebhook($url): bool
    {
        if ($url && !preg_match('#^https://[^\s]+$#i', $url)) {
            $this->error('--webhook must be an https:// URL.');
            return false;
        }

        return true;
    }
}
