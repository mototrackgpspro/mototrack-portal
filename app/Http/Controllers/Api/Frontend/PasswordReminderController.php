<?php

namespace App\Http\Controllers\Api\Frontend;

use Illuminate\Http\Request;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Services\PasswordResetOtpService;

/**
 * Password reset by OTP sent to the user's phone number (SMS), not email.
 *
 * GET  api/password_reminder  ?phone_number=01XXXXXXXXX           -> sends a 6 digit code by SMS
 * POST api/password_reminder   phone_number, code, password       -> sets the new password
 */
class PasswordReminderController extends BaseController
{
    public function create(Request $request, PasswordResetOtpService $otp)
    {
        $otp->send($this->phoneInput($request));

        return ['success' => 1];
    }

    public function store(Request $request, PasswordResetOtpService $otp)
    {
        $phone = $this->phoneInput($request);

        $request->validate([
            'code'     => 'required',
            'password' => 'required|secure_password',
        ]);

        $otp->reset($phone, $request->code, $request->password);

        return ['success' => 1];
    }

    /**
     * phone_number is the main field; `phone` / `email` are still accepted so older app builds keep working.
     */
    private function phoneInput(Request $request): string
    {
        $phone = trim((string) ($request->input('phone_number') ?: ($request->input('phone') ?: $request->input('email'))));

        if ($phone === '') {
            throw new ValidationException(['phone_number' => trans('validation.required', ['attribute' => 'phone number'])]);
        }

        return $phone;
    }
}
