<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The admin's "Email students" switch on actions that mail students (owner request 2026-12-11). The action always
 * happens and in-app notifications are still created; only the email is skipped when the switch is off. A request
 * without the field keeps the old behaviour (email sent), so older clients and scripts are unaffected.
 */
final class EmailChoice
{
    public const FIELD = 'send_email';

    public static function wanted(Request $request): bool
    {
        return $request->boolean(self::FIELD, true);
    }
}
