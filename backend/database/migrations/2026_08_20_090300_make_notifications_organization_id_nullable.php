<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-070 Consequence — gap found during build, not at design
 * time: `notifications.organization_id` was `NOT NULL` since its original
 * migration (every recipient so far has been an agent/leader, always
 * org-scoped). ADR-070's `notifyPlatformAdmins()` is the first call site to
 * notify a platform_admin (organization_id=null) — insert would otherwise
 * fail at the DB level. FK constraint itself is untouched, only nullability.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable(false)->change();
        });
    }
};
