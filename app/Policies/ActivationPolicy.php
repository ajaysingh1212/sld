<?php

namespace App\Policies;

use App\Models\Activation;
use App\Models\Party;
use App\Models\User;

class ActivationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canRequestActivation() || $user->hasModulePermission('activation', 'view');
    }

    public function create(User $user): bool
    {
        return $user->canRequestActivation();
    }

    public function view(User $user, Activation $activation): bool
    {
        return $user->isAdministrator() || Party::query()->where('user_id', $user->id)->where('business_record_id', $activation->party_id)->exists();
    }

    public function update(User $user, Activation $activation): bool
    {
        return $user->isAdministrator() && ! in_array($activation->status, ['rejected', 'replaced'], true);
    }

    public function review(User $user, Activation $activation): bool
    {
        return $user->isAdministrator();
    }
}
