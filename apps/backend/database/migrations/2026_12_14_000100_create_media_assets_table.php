<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Media asset records. In Sprint 1 this only stores metadata: there is no upload UI yet.
 * Licence and source columns make the database the system of record for the asset register.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('disk', 32);
            $table->string('path', 512);
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt_text', 500)->nullable();
            $table->string('caption', 500)->nullable();
            // public | private. Private by default; the procurement documents planned for later depend on this.
            $table->string('visibility', 16)->default('private')->index();
            $table->string('source_url', 2048)->nullable();
            $table->string('creator')->nullable();
            $table->string('licence')->nullable();
            $table->string('licence_url', 2048)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['disk', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
    }
};
