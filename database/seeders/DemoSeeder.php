<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;
use App\ModuleCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data may only be seeded outside production.');
        }
        $this->call([RoleSeeder::class, PermissionSeeder::class]);
        DB::transaction(function (): void {
            $users = [];
            $permissions = [];
            foreach (ModuleCatalog::all() as $module => $label) {
                if (in_array($module, ['roles', 'permissions', 'users', 'groups'], true)) {
                    continue;
                }
                $permissions[$module] = ModuleCatalog::isReport($module) || $module === 'activity'
                    ? ['view'] : ['view', 'create', 'edit', 'delete'];
            }
            foreach (['super-admin' => 'Super Admin', 'admin' => 'Admin', 'company' => 'Company', 'cnf' => 'CNF', 'distributor' => 'Distributor', 'dealer' => 'Dealer'] as $key => $name) {
                $role = Role::query()->where('system_key', $key)->sole();
                if (! in_array($key, ['super-admin', 'admin'], true) && $role->permissions === [] && ! User::query()->where('email', $key.'@sld.test')->exists()) {
                    $role->update(['permissions' => $permissions]);
                }
                $user = User::query()->firstOrNew(['email' => $key.'@sld.test']);
                $isNew = ! $user->exists;
                if ($isNew) {
                    $user->forceFill(['name' => 'SLD '.$name, 'password' => 'Sld@Demo123!', 'email_verified_at' => now(), 'role_id' => $role->id])->save();
                    Activity::record($user, 'Created demo account', $user, null, $user->toArray());
                }
                $users[$key] = $user;
            }
            $admin = $users['super-admin'];
            $group = UserGroup::query()->firstOrCreate(['name' => 'Demo · SLD distribution network']);
            $group->members()->syncWithoutDetaching(array_map(fn (User $user): int => $user->id, $users));
            if (! Activity::query()->where('subject_type', UserGroup::class)->where('subject_id', $group->id)->exists()) {
                Activity::record($admin, 'Created demo group', $group, null, ['name' => $group->name, 'members' => $group->members()->pluck('users.id')->all()]);
            }

            $this->entry('party-groups', 'DEMO-PG-01', 'Channel partners', $admin, $group);
            $this->entry('item-types', 'DEMO-IT-01', 'SLD tracking devices', $admin, $group);
            $parties = [
                $this->entry('parties', 'DEMO-PTY-01', 'Apex Mobility · Delhi', $users['company'], $group),
                $this->entry('parties', 'DEMO-PTY-02', 'Horizon Distribution · Lucknow', $users['cnf'], $group),
                $this->entry('parties', 'DEMO-PTY-03', 'Prime Auto Solutions · Jaipur', $users['distributor'], $group),
            ];
            $items = [
                $this->entry('items', 'DEMO-SKU-01', 'SLD Pro · GPS Device', $users['company'], $group),
                $this->entry('items', 'DEMO-SKU-02', 'SLD Connect · Vehicle Tracker', $users['company'], $group),
                $this->entry('items', 'DEMO-SKU-03', 'SLD Lite · Compact Tracker', $users['company'], $group),
            ];
            foreach (range(0, 6) as $day) {
                foreach ($items as $index => $item) {
                    $this->entry('purchase', 'DEMO-PUR-'.$day.'-'.$index, 'Device purchase · '.$item->name, $users['cnf'], $group, [
                        'record_date' => today()->subDays(6 - $day)->toDateString(), 'item_id' => $item->id, 'party_id' => $parties[0]->id,
                        'quantity' => 20 + $day * 2, 'rate_paise' => 125000 + $index * 25000, 'tax_basis_points' => 1800,
                    ]);
                    $this->entry('sales-invoice', 'DEMO-SAL-'.$day.'-'.$index, 'Sales invoice · '.$item->name, $users['distributor'], $group, [
                        'record_date' => today()->subDays(6 - $day)->toDateString(), 'item_id' => $item->id, 'party_id' => $parties[2]->id,
                        'quantity' => 8 + $day, 'rate_paise' => 175000 + $index * 30000, 'tax_basis_points' => 1800,
                    ]);
                }
            }
            foreach (['smart-purchase', 'purchase-estimate', 'purchase-return', 'payout', 'sales-return', 'credit-notes', 'replacement', 'payment-in', 'estimate-quotation', 'delivery-challan', 'special-stocks-out'] as $index => $module) {
                $this->entry($module, 'DEMO-DOC-'.strtoupper($module), ModuleCatalog::label($module).' · Apex Mobility', $users[$index % 2 ? 'dealer' : 'cnf'], $group, [
                    'item_id' => $items[0]->id, 'party_id' => $parties[0]->id, 'quantity' => 2, 'rate_paise' => 150000, 'tax_basis_points' => 1800,
                    'status' => in_array($module, ['purchase-estimate', 'estimate-quotation', 'replacement', 'delivery-challan'], true) ? 'draft' : 'posted',
                ]);
            }
            foreach (['bank-accounts' => 'SLD Operations · HDFC Bank', 'cheque-book' => 'HDFC Cheque Book · 100101–100150', 'bank-transactions' => 'Channel partner payment received', 'cost-centers' => 'North India operations', 'sub-cost-centers' => 'Delhi sales office'] as $module => $name) {
                $this->entry($module, 'DEMO-'.strtoupper($module), $name, $users['admin'], $group, ['rate_paise' => $module === 'bank-transactions' ? 12500000 : 0]);
            }
            $this->entry('items', 'DEMO-PRIVATE-DEALER', 'Dealer private device · visible only to dealer and admins', $users['dealer'], null);
            $this->entry('parties', 'DEMO-PRIVATE-COMPANY', 'Company private prospect · restricted ownership', $users['company'], null);
        });
        $this->command?->info('Demo ready: super-admin@sld.test, admin@sld.test, company@sld.test, cnf@sld.test, distributor@sld.test, dealer@sld.test');
        $this->command?->info('Initial password for newly created demo accounts: Sld@Demo123!');
    }

    /** @param array<string, mixed> $attributes */
    private function entry(string $module, string $reference, string $name, User $creator, ?UserGroup $group, array $attributes = []): BusinessRecord
    {
        $record = BusinessRecord::withTrashed()->where('module', $module)->where('reference', $reference)->first();
        if ($record) {
            return $record;
        }
        $data = array_replace([
            'module' => $module, 'reference' => $reference, 'name' => $name, 'created_by' => $creator->id, 'updated_by' => $creator->id,
            'user_group_id' => $group?->id, 'record_date' => today()->toDateString(), 'status' => 'posted', 'quantity' => 1,
            'rate_paise' => 0, 'tax_basis_points' => 0, 'notes' => 'Demo data · for local testing and product walkthroughs.',
        ], $attributes);
        $subtotal = $data['quantity'] * $data['rate_paise'];
        $data['total_paise'] = $subtotal + (int) round($subtotal * $data['tax_basis_points'] / 10000);
        $record = BusinessRecord::query()->create($data);
        Activity::record($creator, 'Created', $record, null, $record->toArray());

        return $record;
    }
}
