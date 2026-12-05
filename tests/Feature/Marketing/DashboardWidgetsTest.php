<?php

namespace Tests\Feature\Marketing;

use App\Enums\Role;
use App\Filament\Marketing\Widgets\CampaignBreakdown;
use App\Filament\Marketing\Widgets\CampaignStatsWidget;
use App\Filament\Marketing\Widgets\LeadsTrendChart;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The dashboard widgets load lazily, so opening /marketing alone never renders them: each one is rendered here. */
class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->actingAs(User::factory()->withRole(Role::MediaBuyer)->create());
        Filament::setCurrentPanel('marketing');
    }

    public function test_every_dashboard_widget_renders(): void
    {
        foreach ([CampaignStatsWidget::class, LeadsTrendChart::class, CampaignBreakdown::class] as $widget) {
            Livewire::test($widget)->assertOk();
        }
    }

    public function test_the_breakdown_period_switch_and_export_button_work(): void
    {
        Livewire::test(CampaignBreakdown::class)
            ->assertActionExists('export')
            ->call('setDays', 7)->assertSet('days', 7)
            ->call('setDays', 365)->assertSet('days', 30);
    }
}
