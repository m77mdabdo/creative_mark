<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Setting;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class SiteResilienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_settings_group_is_read_once_per_request_and_forgotten_after_a_write(): void
    {
        Setting::create(['group' => 'contact', 'key' => 'email', 'value' => 'a@example.com']);
        DB::enableQueryLog();

        Setting::group('contact');
        Setting::group('contact');
        $this->assertCount(1, DB::getQueryLog());

        Setting::query()->where('key', 'email')->first()->update(['value' => 'b@example.com']);
        $this->assertSame('b@example.com', Setting::group('contact')['email']);
    }

    public function test_the_live_services_list_is_read_once_per_request(): void
    {
        $this->seed(ContentSeeder::class);
        DB::enableQueryLog();

        $first = Service::liveFor('ar');
        $count = count(DB::getQueryLog());
        $this->assertSame($first, Service::liveFor('ar'));
        $this->assertCount($count, DB::getQueryLog());
    }

    public function test_the_home_page_reads_each_settings_group_and_the_services_once(): void
    {
        $this->seed(ContentSeeder::class);
        DB::enableQueryLog();

        $this->get('/ar')->assertOk();

        $queries = array_count_values(array_map(fn ($q) => $q['query'].json_encode($q['bindings']), DB::getQueryLog()));
        $settings = array_filter($queries, fn ($sql) => str_contains($sql, 'from "settings"'), ARRAY_FILTER_USE_KEY);
        $services = array_filter($queries, fn ($sql) => str_starts_with($sql, 'select * from "services"'), ARRAY_FILTER_USE_KEY);
        $this->assertSame([1], array_values(array_unique($settings)), 'a settings group was read twice');
        $this->assertSame([1], array_values(array_unique($services)), 'the services list was read twice');
    }

    public function test_the_company_number_replaces_the_placeholder_but_not_a_real_number(): void
    {
        $migration = require database_path('migrations/2026_12_05_100000_set_real_contact_numbers.php');

        Setting::updateOrCreate(['group' => 'contact', 'key' => 'whatsapp'], ['value' => '+966 50 000 0000']);
        Setting::updateOrCreate(['group' => 'contact', 'key' => 'phone'], ['value' => '+966 11 222 3333']);
        $migration->up();

        $this->assertSame('+966 57 527 0141', Setting::group('contact')['whatsapp']);
        $this->assertSame('+966 11 222 3333', Setting::group('contact')['phone']);

        Setting::query()->where('key', 'phone')->delete();
        $migration->up();
        $this->assertSame('+966 57 527 0141', Setting::group('contact')['phone']);
    }

    public function test_the_footer_links_call_and_whatsapp_to_the_company_number(): void
    {
        $this->seed(ContentSeeder::class);

        $this->get('/ar')->assertOk()->assertInertia(fn ($page) => $page
            ->where('site.whatsapp', '+966 57 527 0141')
            ->where('site.phone', '+966 57 527 0141'));
    }

    public function test_validation_messages_are_arabic_in_arabic(): void
    {
        app()->setLocale('ar');

        $errors = Validator::make(['email' => 'x'], ['title' => 'required', 'email' => 'email'], [], ['title' => 'عنوان الصفحة', 'email' => 'البريد'])->errors();

        $this->assertSame('حقل عنوان الصفحة مطلوب.', $errors->first('title'));
        $this->assertSame('حقل البريد يجب أن يكون بريدًا إلكترونيًا صالحًا.', $errors->first('email'));
    }

    public function test_day_counts_read_correctly_in_arabic(): void
    {
        app()->setLocale('ar');

        $this->assertSame('7 أيام', trans_choice(':days days', 7, ['days' => 7]));
        $this->assertSame('30 يومًا', trans_choice(':days days', 30, ['days' => 30]));
        app()->setLocale('en');
        $this->assertSame('90 days', trans_choice(':days days', 90, ['days' => 90]));
    }
}
