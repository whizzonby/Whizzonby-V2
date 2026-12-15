<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2 §3.5: records when a verified value was edited, which automatically removed its
 * verification. The admin UI shows "Needs re-verification" until the value is verified again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->timestamp('verification_reset_at')->nullable()->after('verified_by');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn('verification_reset_at');
        });
    }
};
