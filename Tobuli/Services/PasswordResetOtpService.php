<?php

namespace Tobuli\Services;

use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\PasswordResetCode;
use Tobuli\Entities\User;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\SMS\SMSGatewayManager;

/**
 * Password reset by OTP sent to the user's phone number (SMS).
 * Used by the web "Forgot password" page and the API.
 */
class PasswordResetOtpService
{
    /**
     * Finds the user and sends a 6 digit code by SMS.
     */
    public function send(string $phone): User
    {
        $user = $this->findUserByPhone($phone);

        // one SMS per number per minute (stops SMS flooding)
        $lockKey = 'password_reset_otp_lock:' . $user->id;
        if (\Cache::has($lockKey)) {
            throw new ValidationException(['phone_number' => 'Please wait a minute before requesting another code.']);
        }
        \Cache::put($lockKey, 1, 60);

        PasswordResetCode::where('phone_number', $user->phone_number)->delete();

        do {
            $data = ['code' => mt_rand(100000, 999999)];
            $validator = Validator::make($data, ['code' => 'required|unique:password_reset_codes,code']);
        } while ($validator->fails());

        $codeData = PasswordResetCode::create([
            'phone_number' => $user->phone_number,
            'email'        => $user->email,
            'code'         => $data['code'],
            'created_at'   => now(),
        ]);

        $minutes = (int) (PasswordResetCode::LIFESPAN_SECONDS / 60);
        $body = "Your password reset code is {$codeData->code}. It is valid for {$minutes} minutes. Do not share it with anyone.";

        try {
            $this->sendSms($user, $user->phone_number, $body);
        } catch (\Throwable $e) {
            $codeData->delete();
            \Cache::forget($lockKey);

            \Log::error('PasswordResetOtp: SMS failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            throw new ValidationException(['phone_number' => 'Failed to send the OTP SMS. Check SMS gateway settings.']);
        }

        return $user;
    }

    /**
     * Checks the code and sets the new password.
     */
    public function reset(string $phone, $code, string $password): User
    {
        $user = $this->findUserByPhone($phone);

        $passwordReset = PasswordResetCode::where('code', trim((string) $code))
            ->where('phone_number', $user->phone_number)
            ->first();

        if (!$passwordReset) {
            throw new ValidationException(['code' => 'Invalid code.']);
        }

        if (strtotime($passwordReset->created_at) < now()->subSeconds(PasswordResetCode::LIFESPAN_SECONDS)->timestamp) {
            $passwordReset->delete();

            throw new ValidationException(['code' => 'The code has expired. Please request a new one.']);
        }

        $user->password = $password;
        $user->save();

        $passwordReset->delete();

        return $user;
    }

    /**
     * Matches the number as stored, also allowing 01XXXXXXXXX / 8801XXXXXXXXX / +8801XXXXXXXXX variants.
     */
    public function findUserByPhone(string $phone): User
    {
        $phone  = trim($phone);
        $digits = preg_replace('/\D+/', '', $phone);

        if ($digits === '') {
            throw new ValidationException(['phone_number' => trans('validation.required', ['attribute' => 'phone number'])]);
        }

        // Compare digits only, so numbers stored with spaces, dashes, brackets or a +880 / 880 / 0 prefix
        // still match (e.g. "017-1178 8477" = 01711788477 = +8801711788477).
        $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

        $query = User::query()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '');

        if (strlen($digits) >= 10) {
            $tail = substr($digits, -10); // 1XXXXXXXXX
            $query->whereRaw("RIGHT($clean, 10) = ?", [$tail]);
        } else {
            $query->whereRaw("$clean = ?", [$digits]);
        }

        $users = $query->limit(2)->get();

        if ($users->isEmpty()) {
            throw new ValidationException(['phone_number' => 'No account found with this phone number.']);
        }

        if ($users->count() > 1) {
            throw new ValidationException(['phone_number' => 'More than one account uses this phone number. Please contact support.']);
        }

        return $users->first();
    }

    /**
     * System (admin) SMS gateway; falls back to the user's own gateway if they have one.
     */
    private function sendSms(User $user, string $phone, string $body): void
    {
        $manager = new SMSGatewayManager();
        $system = settings('sms_gateway');

        if (!empty($system) && !empty($system['enabled'])) {
            $manager->loadSender($user, $system)->send($phone, $body);
            return;
        }

        if ($user->canSendSMS()) {
            $manager->loadSender($user)->send($phone, $body);
            return;
        }

        throw new \RuntimeException('System SMS gateway is not enabled (Admin > SMS gateway)');
    }
}
