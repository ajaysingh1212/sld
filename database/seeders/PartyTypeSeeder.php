<?php

namespace Database\Seeders;

class PartyTypeSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->record('party-groups', 'SLD-TYPE-BUYER', 'Buyers', ['notes' => 'Project party type: buyer. External suppliers and retail/fleet customers without a login.']);
        $this->record('party-groups', 'SLD-TYPE-PARTY', 'Channel partners', ['notes' => 'Project party type: party. Company, CNF, distributor and dealer accounts with a linked login.']);
    }
}
