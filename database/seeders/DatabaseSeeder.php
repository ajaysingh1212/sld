<?php

namespace Database\Seeders;

use App\Models\BankAccount;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Party;
use App\Models\StockUnit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The fresh sample dataset cannot be seeded in production.');
        }
        DB::transaction(function (): void {
            $this->call([
                RoleSeeder::class, PermissionSeeder::class, ActivationSeeder::class, ReplacementSeeder::class, UserSeeder::class, UserGroupSeeder::class,
                PartyTypeSeeder::class, PartySeeder::class, ItemTypeSeeder::class, ItemSeeder::class, BankingSeeder::class,
                PurchaseSeeder::class, SmartPurchaseSeeder::class, PurchaseEstimateSeeder::class,
                SalesSeeder::class, PurchaseReturnSeeder::class, PayoutSeeder::class, PaymentInSeeder::class,
            ]);
        });
        $this->command?->info('Fresh SLD data: '.Party::query()->count().' parties, '.Invoice::query()->count().' invoices, '.StockUnit::query()->count().' serialized units, '.InvoicePayment::query()->count().' settlements, '.BankAccount::query()->count().' bank/cash accounts.');
        $this->command?->info('Logins: super-admin@sld.test, admin@sld.test, company@sld.test, cnf@sld.test, distributor@sld.test, dealer@sld.test');
        $this->command?->info('Initial password for new accounts: '.SldSeeder::PASSWORD);
    }
}
