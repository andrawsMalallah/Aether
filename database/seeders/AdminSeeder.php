<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AdminSeeder extends Seeder
{
    /** Makes the first administrator. Aether stays closed until someone signs in and takes the account over. */
    public function run(): void
    {
        // The ADMIN_* settings are temporary, so a later run must work without them.
        if (User::query()->where('is_admin', true)->exists()) {
            return;
        }
        $data = config('admin');
        if (is_string($data['email'] ?? null)) {
            // Sign-in lowercases what is typed, so an address stored with capitals could never sign in.
            $data['email'] = strtolower(trim($data['email']));
        }
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        // Never put bootstrap credentials or validator input into exception context.
        if ($validator->fails()) {
            throw new RuntimeException('Provide valid admin bootstrap configuration and a strong password of at least 12 characters.');
        }
        if (User::query()->where('email', $data['email'])->exists()) {
            throw new RuntimeException('An account already uses the bootstrap email. It has not been promoted or changed.');
        }
        $user = new User;
        $user->forceFill([
            'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
            'is_admin' => true, 'must_change_password' => true, 'must_change_email' => true,
        ])->save();
    }
}
