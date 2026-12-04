<?php

namespace App\Mail;

use App\Filament\Resources\CampaignLeads\CampaignLeadResource;
use App\Models\CampaignLead;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Alert to the team for a new landing-page lead. Replying goes to the lead when they gave an email. */
class NewCampaignLead extends Mailable
{
    private const STRINGS = [
        'ar' => ['subject' => 'عميل جديد من حملة :ref · :name', 'intro' => 'وصل عميل جديد من صفحة هبوط.', 'client' => 'العميل', 'source' => 'المصدر',
            'name' => 'الاسم', 'phone' => 'الهاتف', 'email' => 'البريد', 'company' => 'الشركة', 'country' => 'الدولة', 'page' => 'صفحة الهبوط',
            'campaign' => 'الحملة', 'message' => 'الرسالة', 'open' => 'فتح في لوحة التحكم', 'direct' => 'زيارة مباشرة'],
        'en' => ['subject' => 'New campaign lead :ref · :name', 'intro' => 'A new lead arrived from a landing page.', 'client' => 'Client', 'source' => 'Source',
            'name' => 'Name', 'phone' => 'Phone', 'email' => 'Email', 'company' => 'Company', 'country' => 'Country', 'page' => 'Landing page',
            'campaign' => 'Campaign', 'message' => 'Message', 'open' => 'Open in the dashboard', 'direct' => 'Direct visit'],
    ];

    public function __construct(public CampaignLead $lead) {}

    private function s(string $key): string
    {
        $locale = config('consultation.staff_locale') === 'en' ? 'en' : 'ar';

        return self::STRINGS[$locale][$key];
    }

    public function envelope(): Envelope
    {
        $name = str_replace(["\r", "\n"], ' ', $this->lead->name);

        return new Envelope(
            subject: strtr($this->s('subject'), [':ref' => $this->lead->reference, ':name' => $name]),
            replyTo: $this->lead->email ? [new Address($this->lead->email, $name)] : [],
        );
    }

    public function content(): Content
    {
        $lead = $this->lead;
        $a = $lead->attribution;
        $pairs = fn (array $map) => array_map(fn ($k, $v) => [$k, $v], array_keys($map), array_values($map));
        $rows = array_filter([
            $this->s('name') => $lead->name, $this->s('phone') => $lead->phone, $this->s('email') => $lead->email,
            $this->s('company') => $lead->company, $this->s('country') => $lead->country ? strtoupper($lead->country) : null,
        ]);
        $source = array_filter([
            $this->s('page') => $lead->landingPage?->title,
            $this->s('source') => $a ? trim($a->utm_source.' / '.$a->utm_medium, ' /') : $this->s('direct'),
            $this->s('campaign') => $a?->utm_campaign,
        ]);

        return new Content(view: 'mail.campaign-lead-staff', with: [
            'locale' => config('consultation.staff_locale') === 'en' ? 'en' : 'ar',
            'title' => $this->s('intro'), 'kicker' => $this->s('intro'), 'preheader' => $lead->reference,
            'intro' => $this->s('intro'), 'clientLabel' => $this->s('client'), 'sourceLabel' => $this->s('source'),
            'messageLabel' => $this->s('message'), 'openLabel' => $this->s('open'),
            'clientRows' => $pairs($rows), 'sourceRows' => $pairs($source),
            'dashboardUrl' => CampaignLeadResource::getUrl('view', ['record' => $lead], panel: 'admin'),
        ]);
    }
}
