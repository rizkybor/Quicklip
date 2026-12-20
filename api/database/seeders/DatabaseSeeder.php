<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\WorkspaceProvisioner;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PlanSeeder::class);

        if (! User::where('email', 'contact@jcdigital.co.id')->exists()) {
            $user = User::create(['name' => 'Demo Kreator', 'email' => 'contact@jcdigital.co.id', 'password' => 'password']);
            app(WorkspaceProvisioner::class)->createDefault($user);
        }
    }
}
