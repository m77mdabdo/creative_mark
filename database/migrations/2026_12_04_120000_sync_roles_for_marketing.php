<?php

use Database\Seeders\RbacSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the Media Buyer role and the marketing.* permissions on deploy. RbacSeeder only syncs roles and
 * permissions with App\Auth\PermissionMatrix and is safe to run repeatedly; no user or content data is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RbacSeeder)->run();
    }

    public function down(): void
    {
        // Roles stay; the previous matrix is restored by deploying the previous release and seeding again.
    }
};
