<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skema domain Quicklip (PRD § Data model).
 * Semua data tenant di-scope ke workspace_id; primary key UUID v7.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('name');
            $table->unsignedInteger('price_idr');
            $table->unsignedInteger('monthly_credits');
            $table->unsignedInteger('max_video_minutes');
            $table->unsignedSmallInteger('max_channels')->default(0);
            $table->jsonb('features')->default('{}');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->foreignUuid('owner_id')->constrained('users');
            $table->foreignUuid('plan_id')->constrained('plans');
            $table->integer('credit_balance')->default(0);
            $table->jsonb('custom_vocabulary')->default('[]');
            $table->timestamps();
            $table->softDeletes();
            $table->index('owner_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('current_workspace_id')->references('id')->on('workspaces')->nullOnDelete();
        });

        Schema::create('workspace_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16); // owner | editor | viewer
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        Schema::create('youtube_channels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('channel_id');
            $table->string('title');
            $table->string('thumbnail_url')->nullable();
            $table->text('access_token_enc')->nullable();
            $table->text('refresh_token_enc')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->boolean('is_mock')->default(false);
            $table->timestamps();
            $table->unique(['workspace_id', 'channel_id']);
        });

        Schema::create('brand_kits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name')->default('Brand kit');
            $table->string('font')->nullable();
            $table->jsonb('colors')->default('{}');
            $table->string('logo_path')->nullable();
            $table->string('caption_template')->default('bold_pop');
            $table->timestamps();
            $table->index('workspace_id');
        });

        Schema::create('source_videos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('uploaded_by')->constrained('users');
            $table->string('origin', 16)->default('upload'); // upload | youtube
            $table->string('title');
            $table->string('original_filename')->nullable();
            $table->string('mime', 64)->nullable();
            $table->string('storage_key')->nullable();
            $table->string('proxy_key')->nullable();
            $table->string('thumbnail_key')->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedBigInteger('uploaded_bytes')->default(0);
            $table->unsignedInteger('duration_sec')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            // uploading | uploaded | processing | ready | failed
            $table->string('status', 16)->default('uploading');
            $table->text('error')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['workspace_id', 'created_at']);
            $table->index('status');
        });

        Schema::create('transcripts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_video_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('language', 8)->default('id');
            $table->jsonb('words');
            $table->jsonb('speakers')->default('[]');
            $table->timestamps();
        });

        Schema::create('processing_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('source_video_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24)->default('clip');
            // queued | running | succeeded | failed
            $table->string('status', 16)->default('queued');
            $table->jsonb('settings')->default('{}');
            $table->unsignedInteger('credits_reserved')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('source_video_id');
        });

        Schema::create('job_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('processing_job_id')->constrained()->cascadeOnDelete();
            $table->string('name', 24);
            // pending | running | succeeded | failed
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('attempt')->default(0);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->jsonb('meta')->default('{}');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['processing_job_id', 'name']);
        });

        Schema::create('clips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('source_video_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('processing_job_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('rank')->default(0);
            $table->unsignedInteger('start_ms');
            $table->unsignedInteger('end_ms');
            $table->unsignedTinyInteger('viral_score');
            $table->text('hook');
            $table->text('reason')->nullable();
            $table->boolean('standalone_context')->default(true);
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->jsonb('hashtags')->default('[]');
            $table->jsonb('title_options')->default('[]');
            $table->string('caption_template', 24)->default('bold_pop');
            $table->jsonb('caption_style')->default('{}');
            $table->jsonb('caption_overrides')->default('{}'); // index kata → teks hasil edit user
            $table->jsonb('crop')->default('{}');
            $table->jsonb('quality')->default('{}');
            $table->string('preview_key')->nullable();
            $table->string('thumbnail_key')->nullable();
            $table->string('final_key')->nullable();
            $table->boolean('final_stale')->default(true);
            // candidate | rendering | ready | failed
            $table->string('status', 16)->default('candidate');
            $table->string('render_status', 16)->nullable(); // queued | rendering | done | failed
            $table->boolean('edited')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['source_video_id', 'viral_score']);
        });

        Schema::create('publications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('clip_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('youtube_channel_id')->constrained()->restrictOnDelete();
            $table->string('youtube_video_id')->nullable();
            $table->string('title', 100);
            $table->text('description')->nullable();
            $table->jsonb('tags')->default('[]');
            $table->string('privacy', 16)->default('public');
            $table->timestamp('publish_at')->nullable();
            // scheduled | uploading | published | failed
            $table->string('status', 16)->default('scheduled');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['status', 'publish_at']);
            $table->index('youtube_video_id');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('plans');
            $table->string('status', 16); // active | canceled | past_due
            $table->string('interval', 8)->default('month');
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->string('gateway', 16);
            $table->string('gateway_ref')->unique();
            $table->timestamps();
            $table->index('workspace_id');
        });

        Schema::create('credit_ledger', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->integer('delta');
            $table->string('reason', 16); // grant | consume | refund | topup
            $table->string('ref_type')->nullable();
            $table->uuid('ref_id')->nullable();
            $table->integer('balance_after');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount_idr');
            $table->string('purpose', 16); // subscription | topup
            $table->foreignUuid('plan_id')->nullable()->constrained('plans');
            $table->string('gateway', 16);
            $table->string('gateway_ref')->unique();
            $table->string('status', 16); // pending | paid | failed | expired
            $table->timestamp('paid_at')->nullable();
            $table->jsonb('raw')->default('{}');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payments', 'credit_ledger', 'subscriptions', 'publications', 'clips', 'job_steps',
            'processing_jobs', 'transcripts', 'source_videos', 'brand_kits', 'youtube_channels',
            'workspace_members'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropForeign(['current_workspace_id']));
        Schema::dropIfExists('workspaces');
        Schema::dropIfExists('plans');
    }
};
