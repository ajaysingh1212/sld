<?php

namespace Database\Seeders;

use App\Models\BusinessRecord;

class PartySeeder extends SldSeeder
{
    public function run(): void
    {
        $parties = [
            ['SLD-PARTY-SUPPLIER', 'Bihar Device Manufacturing', null, 'Patna', '800001'],
            ['SLD-PARTY-COMPANY', 'SLD Bihar Company', 'company', 'Patna', '800001'],
            ['SLD-PARTY-CNF', 'Magadh CNF', 'cnf', 'Gaya', '823001'],
            ['SLD-PARTY-DISTRIBUTOR', 'Patna Distributor', 'distributor', 'Patna', '800020'],
            ['SLD-PARTY-DEALER', 'Patna Auto Dealer', 'dealer', 'Patna', '800001'],
            ['SLD-PARTY-RETAIL', 'Patna Transport Services', null, 'Patna', '800001'],
            ['SLD-PARTY-FLEET', 'Magadh Fleet Services', null, 'Gaya', '823001'],
        ];
        foreach ($parties as $index => [$reference, $name, $role, $district, $pincode]) {
            $record = $this->record('parties', $reference, $name);
            $profile = $record->partyProfile()->sole();
            if (! $record->wasRecentlyCreated) {
                continue;
            }
            $profile->update([
                'name' => $name, 'reference' => $reference, 'type' => $role ? 'party' : 'buyer',
                'user_id' => $role ? $this->actor($role)->id : null,
                'party_group_id' => BusinessRecord::query()->where('reference', $role ? 'SLD-TYPE-PARTY' : 'SLD-TYPE-BUYER')->sole()->id,
                'contact_person' => $name.' Office', 'phone' => '90000000'.str_pad((string) ($index + 10), 2, '0', STR_PAD_LEFT),
                'contact_email' => $role ? $role.'@sld.test' : 'contact'.($index + 1).'@sld.test',
                'business_type' => 'company', 'address_line_1' => 'SLD Business Park', 'state' => 'Bihar', 'district' => $district, 'city' => $district,
                'pincode' => $pincode, 'gst_registration' => 'regular', 'gstin' => '10ABCDE1234F1Z5', 'pan' => 'ABCDE1234F',
                'opening_balance_paise' => 0, 'opening_balance_type' => $reference === 'SLD-PARTY-SUPPLIER' ? 'payable' : 'receivable',
                'credit_limit_paise' => 50000000, 'credit_days' => 15, 'bank_name' => 'State Bank of India',
                'account_holder' => $name, 'account_number' => '1000000000'.($index + 1), 'ifsc' => 'SBIN0000001', 'bank_branch' => $district,
            ]);
        }
    }
}
