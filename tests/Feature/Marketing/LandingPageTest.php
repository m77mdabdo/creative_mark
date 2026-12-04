<?php

namespace Tests\Feature\Marketing;

use App\Enums\Role;
use App\Filament\Marketing\Resources\LandingPages\Pages\CreateLandingPage;
use App\Mail\NewCampaignLead;
use App\Marketing\Attribution;
use App\Models\CampaignLead;
use App\Models\LandingPage;
use App\Models\LandingPageStat;
use App\Models\NotificationRecipient;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

/** MB-05: landing pages built in the marketing dashboard, their lead form and their counters. */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    private LandingPage $page;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RbacSeeder::class, ContentSeeder::class]);
        Mail::fake();
        NotificationRecipient::create(['name' => 'Sales', 'email' => 'sales@example.org']);
        $this->page = LandingPage::create([
            'slug' => 'start-in-riyadh', 'locale' => 'en', 'title' => 'Start in Riyadh', 'status' => 'published', 'service' => 'company-formation',
            'blocks' => [
                ['type' => 'hero', 'data' => ['headline' => 'Your company in Riyadh in 30 days', 'points' => ['One team', '<b>bold</b>'], 'media' => 'nope']],
                ['type' => 'faq', 'data' => ['title' => 'Questions', 'items' => [['question' => 'How long?', 'answer' => 'It depends.']]]],
                ['type' => 'evil', 'data' => ['html' => '<script>alert(1)</script>']],
            ],
            'form' => ['fields' => ['email', 'country'], 'required' => ['email'], 'submit' => 'Get my plan'],
        ]);
    }

    private function lead(array $overrides = []): array
    {
        return ['name' => 'Sara Ahmed', 'phone' => '+966 55 123 4567', 'email' => 'Sara@Example.org', 'country' => 'eg',
            'consent' => true, 'website' => '', 'form_token' => encrypt((string) (time() - 30)), ...$overrides];
    }

    public function test_a_published_page_renders_its_blocks_without_unknown_ones(): void
    {
        $this->get('/en/lp/start-in-riyadh')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('LandingPage')
            ->where('page.title', 'Start in Riyadh')
            ->has('page.blocks', 2)
            ->where('page.blocks.0.data.headline', 'Your company in Riyadh in 30 days')
            ->where('page.form.fields', ['email', 'country'])
            ->where('page.form.required', ['email'])
            ->where('draft', false)
            ->has('countries')
            ->where('submitted', null));
    }

    public function test_drafts_and_other_languages_are_not_public(): void
    {
        $this->page->update(['status' => 'draft']);
        $this->get('/en/lp/start-in-riyadh')->assertNotFound();
        $this->get('/ar/lp/start-in-riyadh')->assertNotFound();

        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();
        $this->actingAs($buyer)->get('/en/lp/start-in-riyadh')->assertOk()->assertInertia(fn (Assert $p) => $p->where('draft', true));
    }

    public function test_views_are_counted_once_per_session_and_never_for_bots_or_staff(): void
    {
        $this->get('/en/lp/start-in-riyadh');
        $this->withSession(["lp-seen.{$this->page->id}" => true])->get('/en/lp/start-in-riyadh');
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/en/lp/start-in-riyadh');
        $this->actingAs(User::factory()->withRole(Role::MediaBuyer)->create())->get('/en/lp/start-in-riyadh');

        $this->assertSame(1, (int) LandingPageStat::query()->sum('views'));
    }

    public function test_a_lead_is_stored_with_its_campaign_counted_and_the_team_emailed(): void
    {
        $touch = ['utm_source' => 'meta', 'utm_medium' => 'paid_social', 'utm_campaign' => 'riyadh-formation', 'fbclid' => 'IwAR123'];

        $this->withCookie(Attribution::COOKIE, json_encode($touch))->post('/en/lp/start-in-riyadh', $this->lead())
            ->assertRedirect('/en/lp/start-in-riyadh#lead-form')->assertSessionHas('landing_lead');

        $lead = CampaignLead::with('attribution')->sole();
        $this->assertMatchesRegularExpression('/^LP-\d{6}-[2-9A-HJ-NP-Z]{4}$/', $lead->reference);
        $this->assertSame('sara@example.org', $lead->email);
        $this->assertSame('company-formation', $lead->service);
        $this->assertSame('riyadh-formation', $lead->attribution->utm_campaign);
        $this->assertSame('IwAR123', $lead->attribution->fbclid);
        $this->assertSame(1, (int) LandingPageStat::query()->sum('leads'));
        Mail::assertSent(NewCampaignLead::class, fn ($m) => $m->hasTo('sales@example.org') && $m->hasReplyTo('sara@example.org'));
        $this->assertNotNull($lead->fresh()->notified_at);

        $this->withSession(['landing_lead' => ['page' => $this->page->id, 'reference' => $lead->reference, 'count' => true]])
            ->get('/en/lp/start-in-riyadh')->assertInertia(fn (Assert $p) => $p->where('submitted.reference', $lead->reference)->where('submitted.countLead', true));
    }

    public function test_the_form_only_accepts_the_fields_the_page_shows(): void
    {
        $this->post('/en/lp/start-in-riyadh', $this->lead(['company' => 'Acme']))->assertSessionHasErrors('company');
        $this->post('/en/lp/start-in-riyadh', $this->lead(['email' => '']))->assertSessionHasErrors('email');
        $this->post('/en/lp/start-in-riyadh', $this->lead(['name' => '<b>Sara</b>']))->assertSessionHasErrors('name');
        $this->post('/en/lp/start-in-riyadh', $this->lead(['phone' => 'call me']))->assertSessionHasErrors('phone');
        $this->post('/en/lp/start-in-riyadh', $this->lead(['consent' => false]))->assertSessionHasErrors('consent');
        $this->post('/en/lp/start-in-riyadh', $this->lead(['form_token' => encrypt((string) time())]))->assertSessionHasErrors('form_token');
        $this->assertSame(0, CampaignLead::count());
    }

    public function test_honeypot_submissions_are_thanked_but_not_stored_or_counted(): void
    {
        $this->post('/en/lp/start-in-riyadh', $this->lead(['website' => 'http://spam.example']))->assertRedirect()
            ->assertSessionHas('landing_lead', fn ($v) => str_ends_with($v['reference'], '-0000') && $v['count'] === false);
        $this->assertSame(0, CampaignLead::count());
        Mail::assertNothingSent();
    }

    public function test_one_phone_number_cannot_flood_the_form(): void
    {
        $this->post('/en/lp/start-in-riyadh', $this->lead());
        $this->post('/en/lp/start-in-riyadh', $this->lead());
        $this->post('/en/lp/start-in-riyadh', $this->lead())->assertSessionHasErrors('form');
        $this->assertSame(2, CampaignLead::count());
    }

    public function test_media_buyers_see_leads_masked_and_sales_see_them_in_full(): void
    {
        $this->post('/en/lp/start-in-riyadh', $this->lead());
        $lead = CampaignLead::sole();
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();
        $sales = User::factory()->withRole(Role::SalesManager)->create();

        $this->actingAs($buyer)->get('/marketing/campaign-leads')->assertOk()->assertDontSee('+966 55 123 4567')->assertSee('567');
        $this->actingAs($buyer)->get("/marketing/campaign-leads/{$lead->id}")->assertOk()->assertDontSee('sara@example.org')->assertDontSee('Sara Ahmed');
        $this->actingAs($sales)->get("/admin/campaign-leads/{$lead->id}")->assertOk()->assertSee('sara@example.org')->assertSee('Sara Ahmed');
        $this->assertSame(str_repeat('•', 13).'567', CampaignLead::mask('+966 55 123 4567'));
        $this->assertSame('s•••@example.org', CampaignLead::mask('sara@example.org'));
    }

    public function test_a_media_buyer_creates_a_page_from_the_dashboard(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('marketing'));
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();

        Livewire::actingAs($buyer)->test(CreateLandingPage::class)
            ->fillForm(['title' => 'Cairo investors', 'slug' => 'cairo-investors', 'locale' => 'ar', 'status' => 'published',
                'blocks' => [['type' => 'hero', 'data' => ['headline' => 'استثمر في السعودية', 'points' => []]]]])
            ->call('create')->assertHasNoFormErrors();

        $page = LandingPage::where('slug', 'cairo-investors')->sole();
        $this->assertSame($buyer->id, $page->created_by);
        $this->assertNotNull($page->published_at);
        $this->get('/ar/lp/cairo-investors')->assertOk();
    }

    public function test_slugs_must_be_safe_and_unique_per_language(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('marketing'));
        $buyer = User::factory()->withRole(Role::MediaBuyer)->create();
        $hero = [['type' => 'hero', 'data' => ['headline' => 'x', 'points' => []]]];

        Livewire::actingAs($buyer)->test(CreateLandingPage::class)
            ->fillForm(['title' => 'Dup', 'slug' => 'start-in-riyadh', 'locale' => 'en', 'status' => 'draft', 'blocks' => $hero])
            ->call('create')->assertHasFormErrors(['slug']);
        Livewire::actingAs($buyer)->test(CreateLandingPage::class)
            ->fillForm(['title' => 'Bad', 'slug' => '../Admin', 'locale' => 'en', 'status' => 'draft', 'blocks' => $hero])
            ->call('create')->assertHasFormErrors(['slug']);
        Livewire::actingAs($buyer)->test(CreateLandingPage::class)
            ->fillForm(['title' => 'Same slug, other language', 'slug' => 'start-in-riyadh', 'locale' => 'ar', 'status' => 'draft', 'blocks' => $hero])
            ->call('create')->assertHasNoFormErrors();
    }

    public function test_landing_pages_stay_out_of_search_engines(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/lp/');
    }
}
