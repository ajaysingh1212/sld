<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\User;
use App\Models\UserGroup;

class UserGroupSeeder extends SldSeeder
{
    public function run(): void
    {
        $group = UserGroup::query()->firstOrCreate(['name' => self::GROUP]);
        $members = User::query()->whereIn('email', ['super-admin@sld.test', 'admin@sld.test', 'company@sld.test', 'cnf@sld.test', 'distributor@sld.test', 'dealer@sld.test'])->pluck('id')->all();
        if ($group->wasRecentlyCreated) {
            $group->members()->syncWithoutDetaching($members);
            Activity::record($this->actor(), 'Seeded sharing group', $group, null, ['name' => $group->name, 'members' => $members]);
        }
    }
}
