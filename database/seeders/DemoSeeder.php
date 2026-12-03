<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Credit\CreditLedger;
use App\Support\Usd;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local-only demo account. Never run this against a deployed database: seeded
 * credits and generations would not reconcile with Pixelforge's usage report.
 */
class DemoSeeder extends Seeder
{
    public function run(CreditLedger $ledger): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'demo@pixelforge.test'],
            [
                'name' => 'Demo User',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_admin' => false,
            ],
        );

        if ($user->creditTransactions()->doesntExist()) {
            $ledger->purchase($user, Usd::fromDecimal('10.00'), 'Demo starting balance');
        }
    }
}
