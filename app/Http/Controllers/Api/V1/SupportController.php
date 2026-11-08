<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Support tickets of the customer app. Forwarded to the Amar Team support system (the one the staff app MyTeam uses),
 * so every ticket lands in one place. The customer is found there by the phone number of the logged-in user.
 */
class SupportController extends Controller
{
    public function index()
    {
        return $this->forward('get', 'tickets', ['page' => (int) request()->input('page', 1)]);
    }

    public function store()
    {
        $data = request()->only(['category', 'subject', 'description']);

        return $this->forward('post', 'tickets', $data);
    }

    public function show($id)
    {
        return $this->forward('get', 'tickets/' . (int) $id, []);
    }

    private function forward(string $method, string $path, array $data)
    {
        $url = rtrim((string) config('services.amar_team_support.url'), '/');
        $key = (string) config('services.amar_team_support.key');

        if ($url === '' || $key === '') {
            Log::warning('Support tickets: AMAR_TEAM_SUPPORT_URL or AMAR_TEAM_SUPPORT_KEY is empty (check .env, then php artisan config:clear)');

            return response()->json(['status' => 0, 'message' => 'Support is not available right now.'], 503);
        }

        $phone = $this->phone();
        if (!$phone) {
            return response()->json(['status' => 0, 'message' => 'Add your phone number to your account to use support.'], 422);
        }

        try {
            $response = Http::withHeaders(['X-Support-Key' => $key])
                ->acceptJson()
                ->timeout(15)
                ->{$method}($url . '/ticket/customer/' . $path, $data + ['phone' => $phone]);
        } catch (Throwable $e) {
            Log::error('Support tickets: Amar Team not reachable', ['error' => $e->getMessage()]);

            return response()->json(['status' => 0, 'message' => 'Support is not available right now.'], 503);
        }

        $body = $response->json() ?: [];

        if (!$response->successful()) {
            // 403 = wrong key on our side: the customer cannot fix that
            $status = $response->status() === 403 ? 503 : $response->status();
            if ($status >= 500) {
                // 403 = keys differ; 503 = Amar Team CUSTOMER_TICKETS_EMPLOYEE_ID not set
                Log::warning('Support tickets: Amar Team answered ' . $response->status(), ['message' => $body['message'] ?? null, 'url' => $url]);
            }

            return response()->json([
                'status' => 0,
                'message' => $status === 503 ? 'Support is not available right now.' : ($body['message'] ?? 'Something went wrong.'),
                'errors' => $body['errors'] ?? null,
            ], $status);
        }

        $items = $body['data'] ?? null;
        $items = isset($items['id']) ? $this->clean($items) : array_map([$this, 'clean'], (array) $items);

        return response()->json(['status' => 1, 'data' => $items, 'meta' => $body['meta'] ?? null], $response->status());
    }

    /** The user's phone as 01XXXXXXXXX (how Amar Team stores customers), or null. */
    private function phone(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->user->phone_number);
        $phone = '0' . substr($digits, -10);

        return preg_match('/^01[3-9]\d{8}$/', $phone) ? $phone : null;
    }

    /** Only what the customer should see: no staff names or phones. */
    private function clean(array $ticket): array
    {
        $logs = array_map(function ($log) {
            return [
                'action' => $log['action'] ?? null,
                'level' => $log['level'] ?? null,
                'note' => $log['note'] ?? null,
                'created_at' => $log['created_at'] ?? null,
            ];
        }, (array) ($ticket['logs'] ?? []));

        return [
            'id' => $ticket['id'] ?? null,
            'ticket_no' => $ticket['ticket_no'] ?? null,
            'subject' => $ticket['subject'] ?? null,
            'description' => $ticket['description'] ?? null,
            'category' => $ticket['category'] ?? null,
            'category_label' => $ticket['category_label'] ?? null,
            'level' => $ticket['level'] ?? null,
            'level_label' => $ticket['level_label'] ?? null,
            'status' => $ticket['status'] ?? null,
            'status_label' => $ticket['status_label'] ?? null,
            'solution' => $ticket['solution'] ?? null,
            'resolved_at' => $ticket['resolved_at'] ?? null,
            'created_at' => $ticket['created_at'] ?? null,
            'logs' => $logs,
        ];
    }
}
