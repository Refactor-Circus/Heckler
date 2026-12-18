<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RefactorCircus\Heckler\Support\Tables;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return Tables::connection();
    }

    public function up(): void
    {
        Schema::create(Tables::name('attachments'), function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // No foreign key: the actions and the report's pruning do the
            // cascade, so the tables may live apart.
            $table->ulid('report_id')->index();
            $table->string('disk', 64);
            // A random path, never the uploader's file name.
            $table->string('path', 255);
            // The sanitised base name, at most 120 characters.
            $table->string('name', 120);
            // Sniffed from the content, never the client's header.
            $table->string('mime', 128);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            // pending, clean, infected, unscanned, error.
            $table->string('scan_status', 16)->default('pending');
            $table->timestamp('scanned_at')->nullable();
            $table->string('tracker_attachment_id')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Tables::name('attachments'));
    }
};
