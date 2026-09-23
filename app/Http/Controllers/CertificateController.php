<?php namespace App\Http\Controllers;

use Illuminate\Support\Facades\Crypt;
use SimpleSoftwareIO\QrCode\BaconQrCodeGenerator;
use Tobuli\Entities\Device;

class CertificateController extends Controller
{
    /**
     * Encrypt a device ID into a URL-safe token.
     */
    public static function encryptId($deviceId): string
    {
        return rtrim(strtr(base64_encode(Crypt::encryptString((string) $deviceId)), '+/', '-_'), '=');
    }

    /**
     * Decrypt a URL-safe token back to a device ID. Returns null on failure.
     */
    public static function decryptToken(string $token): ?string
    {
        try {
            $padded = strtr($token, '-_', '+/');
            if ($mod = strlen($padded) % 4)
                $padded .= str_repeat('=', 4 - $mod);

            $id = Crypt::decryptString(base64_decode($padded));

            return ctype_digit($id) ? $id : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    public function show($token)
    {
        $deviceId = self::decryptToken($token);

        if (!$deviceId)
            abort(404);

        $device = Device::with(['users.client', 'icon', 'deviceType'])->find($deviceId);

        if (!$device)
            abort(404);

        return view('certificate', $this->certificateData($device));
    }

    public function download($id)
    {
        abort_unless($this->user && $this->user->perm('devices', 'view'), 403);

        $device = $this->user->accessibleDevices()
            ->with(['users.client', 'icon', 'deviceType', 'traccar'])
            ->findOrFail($id);

        $data = $this->certificateData($device);
        $data['certificate_url'] = route('certificate.show', ['token' => self::encryptId($device->id)]);
        $svg = (new BaconQrCodeGenerator())->format('svg')->size(220)->margin(4)
            ->errorCorrection('M')->generate($data['certificate_url']);
        $data['qr_code'] = 'data:image/svg+xml;base64,' . base64_encode($svg);
        $data['company_logo'] = $this->localLogo($data['company_logo']);

        return response($this->renderPdf($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="certificate-' . $device->id . '.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function renderPdf(array $data): string
    {
        // Render with the installed PDF engine; never return a multi-page certificate.
        for ($fontSize = 12; $fontSize >= 8; $fontSize -= 0.5) {
            $pdf = app('snappy.pdf')->getOutputFromHtml(
                view('online-certificate', $data + ['font_size' => $fontSize])->render(),
                [
                    'page-size' => 'A4', 'orientation' => 'Portrait',
                    'margin-top' => '14mm', 'margin-bottom' => '14mm',
                    'margin-left' => '16mm', 'margin-right' => '16mm',
                    'encoding' => 'UTF-8', 'disable-javascript' => true,
                    'disable-local-file-access' => true,
                ]
            );

            // wkhtmltopdf writes an uncompressed page dictionary for each page.
            if (preg_match_all('~/Type\s*/Page\b~', $pdf) === 1) {
                return $pdf;
            }
        }

        abort(422, 'The certificate details are too long to fit on one A4 page.');
    }

    private function localLogo($logo): ?string
    {
        $path = parse_url((string) $logo, PHP_URL_PATH);
        $root = realpath(public_path());
        $file = $path ? realpath(public_path(ltrim($path, '/'))) : false;

        if (!$file || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
            $file = public_path('images/logo.png');
        }

        if (!is_file($file) || !in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'])) {
            return null;
        }

        return 'data:' . mime_content_type($file) . ';base64,' . base64_encode(file_get_contents($file));
    }

    private function certificateData(Device $device): array
    {
        $user = $device->users->first();
        $client = $user ? $user->client : null;
        $parameters = $device->parameters;
        if (!is_array($parameters)) {
            $parameters = json_decode((string) $parameters, true) ?: [];
        }

        $data = [
            // Company / letterhead
            'company_name'    => settings('main_settings.company_name') ?: settings('main_settings.server_name'),
            'company_address' => settings('main_settings.company_address') ?: 'N/A',
            'company_phone'   => settings('main_settings.phone') ?: 'N/A',
            'company_email'   => settings('main_settings.email') ?: 'N/A',
            'company_logo'    => settings('main_settings.logo') ?: asset('images/logo.png'),
            'btrc_logo'       => 'https://track.itracker.com.bd/img/certificate/logs/btrc.png',
            'brta_logo'       => 'https://track.itracker.com.bd/img/certificate/logs/brta.png',
            'btrc_license'    => settings('main_settings.btrc_license'),

            // Customer / owner
            'customer_name'   => trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? '')) ?: ($user->email ?? 'N/A'),
            'customer_address'=> $client->address ?? 'N/A',
            'customer_phone'  => $user->phone_number ?? 'N/A',
            'customer_email'  => $user->email ?? 'Nil',

            // Vehicle
            'registration_no' => $device->registration_number ?: ($device->plate_number ?: 'N/A'),
            'chassis_no'      => $device->vin ?: 'N/A',
            'engine_no'       => $parameters['engine_no'] ?? 'N/A',
            'vehicle_type'    => $device->deviceType->title ?? 'N/A',
            'brand_model'     => $device->device_model ?: $device->name,
            'sos_button'      => $parameters['sos_button'] ?? 'N/A',

            // Validity
            'certificate_no'  => 'VTS/' . $device->id,
            'issued_at'       => $device->created_at ? $device->created_at->format('d F Y') : now()->format('d F Y'),
            'valid_until'     => $device->expiration_date ? \Carbon\Carbon::parse($device->expiration_date)->format('d F Y') : 'N/A',
            'subscription'    => $device->isExpired() ? 'Expired' : 'Active',
            'subscription_class' => $device->isExpired() ? 'text-danger' : 'status-active',
            'gps_connection'  => $device->getStatus() === Device::STATUS_OFFLINE ? 'Disconnected' : 'Connected',
            'gps_class'       => $device->getStatus() === Device::STATUS_OFFLINE ? 'text-danger' : 'status-connected',
            'installed_at'    => $device->installation_date ? \Carbon\Carbon::parse($device->installation_date)->format('d F Y') : 'N/A',

            // Live track
            'live_track_url'  => settings('main_settings.live_track_url') ?? '#',
        ];

        return $data;
    }
}
