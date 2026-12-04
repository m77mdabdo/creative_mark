<?php

namespace App\Marketing;

use App\Consultation\Notifier;
use App\Filament\Resources\CampaignLeads\CampaignLeadResource;
use App\Mail\NewCampaignLead;
use App\Models\CampaignLead;
use App\Models\NotificationRecipient;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the team about a new landing-page lead: one email per active recipient (the same list as bookings) and a
 * bell notification for the sales staff who follow leads up. A failure is logged without addresses and never
 * loses the lead.
 */
final class LeadNotifier
{
    public function leadCreated(CampaignLead $lead): void
    {
        $lead->loadMissing(['attribution', 'landingPage']);
        $sent = 0;
        foreach (NotificationRecipient::query()->where('active', true)->get() as $recipient) {
            try {
                Mail::to($recipient->email, $recipient->name)->send(new NewCampaignLead($lead));
                $sent++;
            } catch (Throwable $e) {
                Log::warning("Campaign lead {$lead->reference}: team #{$recipient->id}: ".Notifier::describe($e));
            }
        }
        if ($sent > 0) {
            $lead->forceFill(['notified_at' => now()])->save();
        }

        try {
            $staff = User::query()->where('is_active', true)->get()->filter(fn (User $u) => $u->can('leads.assign'));
            if ($staff->isNotEmpty()) {
                Notification::make()
                    ->title(__('New campaign lead').' '.$lead->reference)
                    ->body($lead->name.' · '.($lead->landingPage?->title ?? ''))
                    ->icon('heroicon-o-megaphone')->iconColor('warning')
                    ->actions([Action::make('open')->label(__('Open'))->url(CampaignLeadResource::getUrl('view', ['record' => $lead], panel: 'admin'))])
                    ->sendToDatabase($staff);
            }
        } catch (Throwable $e) {
            Log::warning("Campaign lead {$lead->reference}: dashboard: ".Notifier::describe($e));
        }
    }
}
