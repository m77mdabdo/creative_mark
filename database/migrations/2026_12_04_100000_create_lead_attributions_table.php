<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where each lead came from (docs/media-buying/ARCHITECTURE.md): the campaign parameters and ad click IDs of the
 * visitor's last campaign visit, attached to a consultation request or a landing-page lead. A new table only:
 * existing tables are not changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_attributions', function (Blueprint $t) {
            $t->id();
            $t->morphs('lead');
            $t->string('utm_source', 150)->nullable();
            $t->string('utm_medium', 150)->nullable();
            $t->string('utm_campaign', 150)->nullable();
            $t->string('utm_term', 150)->nullable();
            $t->string('utm_content', 150)->nullable();
            $t->string('gclid', 255)->nullable();
            $t->string('fbclid', 255)->nullable();
            $t->string('ttclid', 255)->nullable();
            $t->string('sccid', 255)->nullable();
            $t->string('landing_path', 300)->nullable();
            $t->string('referrer_host', 190)->nullable();
            $t->timestamp('touched_at')->nullable();
            $t->timestamps();
            $t->index(['utm_source', 'created_at']);
            $t->index(['utm_campaign', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_attributions');
    }
};
