<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Validator;

/**
 * The customer's own account.
 *
 *   POST /api/delete_account   body: password, reason (optional)
 *
 * The account is soft deleted: the row stays (with `deleted_at` and `deleted_reason`), the customer can no longer
 * log in and every token stops working. An admin can restore it from the admin panel.
 */
class AccountController extends Controller
{
    public function destroy(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
            'reason'   => 'sometimes|nullable|string|max:80',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'message' => 'Please enter your password', 'errors' => $validator->errors()], 422);
        }

        $user = $this->user;

        // Admins, managers and demo accounts are removed from the admin panel, never from the app
        if ($user->isGod() || $user->isAdmin() || $user->isManager() || $user->isDemo()) {
            return Response::json(['status' => 0, 'message' => 'This account cannot be deleted from the app. Please contact support.'], 403);
        }

        if (!Hash::check((string) $request->input('password'), (string) $user->getAuthPassword())) {
            return Response::json(['status' => 0, 'message' => 'The password is not correct'], 422);
        }

        $reason = trim((string) $request->input('reason', ''));

        // Stop every way back in first, then soft delete (the row is kept)
        $user->active          = 0;
        $user->api_hash        = null;
        $user->remember_token  = null;
        $user->deleted_reason  = $reason !== '' ? 'self: ' . $reason : 'self (mobile app)';
        $user->save();

        $user->delete();

        return Response::json(['status' => 1, 'message' => 'Your account has been deleted'], 200);
    }
}
