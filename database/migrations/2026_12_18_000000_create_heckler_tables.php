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
        Schema::create(Tables::name('reports'), function (Blueprint $table): void {
            // Identity. `reference` is the only identifier a URL or a person
            // sees; `idempotency_key` is sent on every create attempt.
            $table->ulid('id')->primary();
            $table->string('reference', 40)->unique();
            $table->uuid('idempotency_key')->unique();

            // Reporter and scope: plain morphs, never foreign keys.
            $table->string('user_type', 191);
            $table->string('user_id', 191);
            $table->string('organization_type', 191)->nullable();
            $table->string('organization_id', 191)->nullable();

            // Classification.
            $table->string('type', 32);
            $table->string('suggested_type', 32)->nullable();
            $table->string('sentiment', 16)->nullable();
            $table->string('priority', 16)->nullable();
            $table->string('flag', 16)->nullable();

            // Context. Never the IP address.
            $table->string('surface', 32);
            $table->string('server', 191)->nullable();
            $table->string('page', 2048)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->json('metadata')->nullable();

            // The report. `redactions` is a count, never what was found;
            // `message_hash` is the normalised SHA-256 the repeat guard reads.
            $table->text('message');
            $table->char('message_hash', 64);
            $table->unsignedSmallInteger('redactions')->default(0);

            // Consent.
            $table->boolean('contact_consent')->default(false);
            $table->timestamp('contact_consent_at')->nullable();

            // Pipeline. `last_error` holds an exception class and a short
            // code, never message text.
            $table->string('status', 24);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable();

            // The decision filing acts on (triage's, or a reviewer's override).
            $table->json('decision')->nullable();

            // Outcome.
            $table->string('outcome', 16)->nullable();
            $table->string('tracker', 32)->nullable();
            $table->string('issue_id', 191)->nullable();
            $table->string('issue_key', 191)->nullable();
            $table->string('issue_url', 2048)->nullable();
            $table->string('related_key', 191)->nullable();
            $table->string('issue_comment_id', 191)->nullable();
            $table->string('issue_state', 16)->nullable();
            $table->string('issue_resolution', 16)->nullable();

            // What the reporter sees.
            $table->string('public_status', 24);
            $table->string('public_note', 500)->nullable();
            // The public statuses the reporter was already told about (criterion 77).
            $table->json('notified_statuses')->nullable();

            // Triage record.
            $table->string('summary', 255)->nullable();
            $table->text('reasoning')->nullable();

            // Review.
            $table->string('reviewed_by_type', 191)->nullable();
            $table->string('reviewed_by_id', 191)->nullable();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('triaged_at')->nullable();
            $table->timestamp('filed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('public_status');
            $table->index('submitted_at');
            $table->index(['user_type', 'user_id', 'submitted_at']);
            $table->index(['user_type', 'user_id', 'message_hash']);
            $table->index(['tracker', 'issue_key']);
        });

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
        Schema::dropIfExists(Tables::name('reports'));
    }
};
