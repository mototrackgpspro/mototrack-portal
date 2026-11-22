<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\DemoAccountException;
use App\Http\Controllers\Controller;
use CustomFacades\Validators\UserAccountFormValidator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\User;
use Tobuli\Entities\UserSecondaryCredentials;
use Tobuli\Exceptions\ValidationException;

class ProfileController extends Controller
{
    public function show()
    {
        $client = $this->user->client;

        return response()->json([
            'status' => 1,
            'item'   => [
                'first_name'    => $client->first_name ?? null,
                'last_name'     => $client->last_name ?? null,
                'date_of_birth' => $client->birth_date ?? null,
                'address'       => $client->address ?? null,
                'phone_number'  => $this->user->phone_number,
                // login name (username, else the email login) - the app sends it to DGePay like the portal does
                'username'      => $this->user->username ?: $this->user->email,
                'photo_url'     => $this->getPhotoUrl(),
            ],
        ], 200);
    }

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

        // Only password and profile photo can be updated
        $data = Arr::only($data, [
            'password',
            'password_confirmation',
            'photo',
        ]);

        $passwordChanged = false;
        $photoChanged    = false;

        //
        // Password
        //
        if (!empty($data['password'])) {
            if (isDemoUser()) {
                throw new DemoAccountException();
            }

            UserAccountFormValidator::validate('password', $data);

            // Same flow as MyAccountSettingsModalHelper::changePassword()
            $item = $this->user->isMainLogin()
                ? User::find($this->user->id)
                : UserSecondaryCredentials::find($this->user->getLoginSecondaryCredentials()->id);

            $item->update(Arr::only($data, ['password']));

            $passwordChanged = true;
        }

        //
        // Profile photo
        //
        $photo = request()->file('photo');

        // Base64 encoded image (data URI or raw base64)
        if (!$photo && !empty($data['photo']) && is_string($data['photo'])) {
            $photo = base64ToImage($data['photo']);
        }

        if ($photo) {
            $validator = Validator::make(['photo' => $photo], [
                'photo' => 'image|max:5120',
            ]);

            if ($validator->fails()) {
                throw new ValidationException($validator->errors());
            }

            $filename = $this->savePhoto($photo);

            $this->deletePhotoFile();

            $this->user->photo = $filename;
            $this->user->save();

            $photoChanged = true;
        }

        if (!$passwordChanged && !$photoChanged) {
            throw new ValidationException([
                'password' => 'Either password or photo is required.',
            ]);
        }

        return response()->json([
            'status'     => 1,
            'photo_url'  => $this->getPhotoUrl(),
        ], 200);
    }

    /**
     * @param \Symfony\Component\HttpFoundation\File\UploadedFile $photo
     * @return string
     * @throws ValidationException
     */
    private function savePhoto($photo)
    {
        $directory = public_path('images/users');

        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $extension = strtolower($photo->getClientOriginalExtension() ?: 'jpg');
        $filename  = uniqid('user_') . '.' . $extension;

        if (!$photo->move($directory, $filename)) {
            throw new ValidationException(['photo' => trans('global.failed_file_save')]);
        }

        return $filename;
    }

    private function deletePhotoFile()
    {
        if (empty($this->user->photo)) {
            return;
        }

        $path = public_path('images/users/' . $this->user->photo);

        if (File::exists($path)) {
            File::delete($path);
        }
    }

    private function getPhotoUrl()
    {
        if (empty($this->user->photo)) {
            return null;
        }

        return asset('images/users/' . $this->user->photo);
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
