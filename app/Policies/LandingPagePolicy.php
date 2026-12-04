<?php

namespace App\Policies;

use App\Models\LandingPage;
use App\Models\User;

/** Campaign landing pages: built, published and removed by media buyers (marketing.landing). */
class LandingPagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('marketing.landing');
    }

    public function view(User $user, LandingPage $page): bool
    {
        return $user->can('marketing.landing');
    }

    public function create(User $user): bool
    {
        return $user->can('marketing.landing');
    }

    public function update(User $user, LandingPage $page): bool
    {
        return $user->can('marketing.landing');
    }

    public function delete(User $user, LandingPage $page): bool
    {
        return $user->can('marketing.landing');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('marketing.landing');
    }
}
