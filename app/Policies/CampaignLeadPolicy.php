<?php

namespace App\Policies;

use App\Models\CampaignLead;
use App\Models\User;

/**
 * Landing-page leads. Sales (leads.view / leads.update) follow them up in /admin with full contact details;
 * media buyers (marketing.leads) see them read-only in /marketing with contact details masked. Leads are created
 * only by the public form; deleting personal data is a privacy request (Super Admin).
 */
class CampaignLeadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('leads.view') || $user->can('marketing.leads');
    }

    public function view(User $user, CampaignLead $lead): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, CampaignLead $lead): bool
    {
        return $user->can('leads.update');
    }

    public function delete(User $user, CampaignLead $lead): bool
    {
        return $user->can('privacy.requests');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('privacy.requests');
    }

    /** Full name, phone and email; everyone else sees them masked. */
    public static function seesContactDetails(?User $user): bool
    {
        return (bool) $user?->can('leads.view');
    }
}
