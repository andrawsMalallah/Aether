<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** The first administrator, from the ADMIN_* settings. No account has a password written in the code. */
    public function run(): void
    {
        $this->call(AdminSeeder::class);
    }
}
