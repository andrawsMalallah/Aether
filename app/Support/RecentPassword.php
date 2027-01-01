<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Whether the password was confirmed recently, by the rule of "password.confirm". */
final class RecentPassword
{
    public static function given(Request $request): bool
    {
        return now()->timestamp - (int) $request->session()->get('auth.password_confirmed_at', 0) <= config()->integer('auth.password_timeout');
    }
}
