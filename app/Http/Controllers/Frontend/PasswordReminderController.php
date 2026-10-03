<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Services\PasswordResetOtpService;

/**
 * Forgot password (web): phone number -> OTP by SMS -> code + new password.
 */
class PasswordReminderController extends Controller
{
    /** Step 1: phone number form */
    public function create()
    {
        return View::make('front::PasswordReminder.create');
    }

    /** Step 1 submit: send the OTP */
    public function store(PasswordResetOtpService $otp)
    {
        $phone = trim((string) Request::input('phone_number'));

        try {
            $user = $otp->send($phone);
        } catch (ValidationException $e) {
            return Redirect::route('password_reminder.create')->withInput()
                ->with('message', $e->getErrors()->first());
        } catch (\Throwable $e) {
            return Redirect::route('password_reminder.create')->withInput()
                ->with('message', 'Failed to send the OTP SMS. Check SMS gateway settings.');
        }

        Session::put('password_reset_phone', $user->phone_number);

        return Redirect::route('password.reset', ['token' => 'otp'])
            ->with('success', 'An OTP code has been sent to your phone number.');
    }

    /** Step 2: code + new password form */
    public function reset($token = null)
    {
        $phone = Session::get('password_reset_phone');

        if (!$phone) {
            return Redirect::route('password_reminder.create');
        }

        return View::make('front::PasswordReminder.reset')->with(compact('phone'));
    }

    /** Step 2 submit: check the code, set the password */
    public function update(PasswordResetOtpService $otp, $token = null)
    {
        $phone = Session::get('password_reset_phone');

        if (!$phone) {
            return Redirect::route('password_reminder.create');
        }

        $input = Request::only(['code', 'password', 'password_confirmation']);

        $validator = Validator::make($input, [
            'code'     => 'required',
            'password' => 'required|secure_password|confirmed',
        ]);

        if ($validator->fails()) {
            return Redirect::route('password.reset', ['token' => 'otp'])
                ->with('message', $validator->errors()->first());
        }

        try {
            $otp->reset($phone, $input['code'], $input['password']);
        } catch (ValidationException $e) {
            return Redirect::route('password.reset', ['token' => 'otp'])
                ->with('message', $e->getErrors()->first());
        }

        Session::forget('password_reset_phone');

        return Redirect::route('login')->with('success', 'Your password has been reset. Please sign in.');
    }
}
