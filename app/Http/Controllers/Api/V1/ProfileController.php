<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Services\UserClientService;

class ProfileController extends Controller
{
    public function update()
    {
        $data = request()->all();

        $content = request()->getContent();
        $contentType = request()->header('Content-Type', '');

        if ($content) {
            $decoded = json_decode($content, true);

            if (is_array($decoded)) {
                $data = array_merge($data, $decoded);
            } elseif (strpos($contentType, 'multipart/form-data') !== false) {
                $data = array_merge($data, $this->parseMultipartBody($content, $contentType));
            } else {
                parse_str($content, $parsed);
                $data = array_merge($data, $parsed);
            }
        }

        $data = Arr::only($data, [
            'first_name',
            'last_name',
            'date_of_birth',
            'address',
            'phone_number',
        ]);

        $validator = Validator::make($data, [
            'first_name'    => 'nullable|string|max:50',
            'last_name'     => 'nullable|string|max:50',
            'date_of_birth' => 'nullable|date',
            'address'       => 'nullable|string|max:255',
            'phone_number'  => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }

        if (array_key_exists('phone_number', $data)) {
            $this->user->update([
                'phone_number' => $data['phone_number'],
            ]);
        }

        $clientData = Arr::only($data, ['first_name', 'last_name', 'address']);

        if (array_key_exists('date_of_birth', $data)) {
            $clientData['birth_date'] = $data['date_of_birth'];
        }

        if (!empty($clientData)) {
            (new UserClientService($this->user))->update($clientData);
        }

        return response()->json(['status' => 1], 200);
    }

    private function parseMultipartBody(string $content, string $contentType): array
    {
        $params = [];

        if (!preg_match('/boundary=(.+)$/i', $contentType, $matches)) {
            return $params;
        }

        $boundary = trim($matches[1], '"');

        $parts = preg_split("/--" . preg_quote($boundary, '/') . "(?:--)?\r?\n/i", $content);

        if (empty($parts)) {
            return $params;
        }

        $name = null;
        $value = null;

        foreach ($parts as $part) {
            if (trim($part) === '') {
                continue;
            }

            if (preg_match('/Content-Disposition:\s*form-data;\s*name="([^"]+)"/i', $part, $m)) {
                $name = $m[1];
            }

            $value = preg_replace('/^\s*Content-Disposition:.*?\r?\n\r?\n/i', '', $part, 1);
            $value = preg_replace('/\r?\n--' . preg_quote($boundary, '/') . '.*$/s', '', $value);

            if ($name !== null) {
                $params[$name] = rtrim($value, "\r\n");
            }

            $name = null;
        }

        return $params;
    }
}