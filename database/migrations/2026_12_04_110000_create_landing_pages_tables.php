<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campaign landing pages built in the marketing dashboard, the leads their form collects and a daily count of
 * views and leads per page (conversion rate). New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_pages', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80);
            $t->string('locale', 8);
            $t->string('status', 16)->default('draft'); // draft | published
            $t->string('title', 160); // browser title and the name in the dashboard
            $t->string('meta_description', 300)->nullable();
            $t->string('service', 64)->nullable(); // service slug the leads are about
            $t->json('blocks')->nullable();
            $t->json('form')->nullable();
            $t->boolean('show_whatsapp')->default(true);
            $t->timestamp('published_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['locale', 'slug']);
        });

        Schema::create('campaign_leads', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();
            $t->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 16)->default('new'); // new | contacted | qualified | won | lost
            $t->string('name', 120);
            $t->string('phone', 32);
            $t->string('email', 190)->nullable();
            $t->string('company', 160)->nullable();
            $t->string('country', 2)->nullable();
            $t->text('message')->nullable();
            $t->string('service', 64)->nullable();
            $t->string('locale', 8);
            $t->text('notes')->nullable();
            $t->timestamp('consent_at');
            $t->boolean('marketing_consent')->default(false); // accepted advertising cookies when sending
            $t->string('ip_hash', 64)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->timestamp('server_event_at')->nullable(); // Conversions API event sent
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['landing_page_id', 'created_at']);
        });

        Schema::create('landing_page_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('landing_page_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('leads')->default(0);
            $t->unique(['landing_page_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_page_stats');
        Schema::dropIfExists('campaign_leads');
        Schema::dropIfExists('landing_pages');
    }
};
