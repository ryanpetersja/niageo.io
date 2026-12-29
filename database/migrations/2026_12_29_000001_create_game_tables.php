<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Game (docs/game.md): a gamified lens on the real business. Every table
 * is prefixed game_ so the layer stays optional on top of the existing modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row: the player's settings and progress.
        Schema::create('game_states', function (Blueprint $table) {
            $table->id();
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->date('opening_balance_at')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->boolean('auto_send_emails')->default(false);
            $table->unsignedSmallInteger('decay_days')->default(45);
            $table->decimal('monthly_target', 12, 2)->nullable();
            $table->unsignedInteger('xp')->default(0);
            $table->unsignedInteger('streak_days')->default(0);
            $table->unsignedInteger('best_streak')->default(0);
            $table->date('last_cleared_on')->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();
        });

        // Real money in and out. amount is signed: income +, expense -, adjustment either.
        Schema::create('game_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->decimal('amount', 12, 2);
            $table->date('entry_date');
            $table->string('memo')->nullable();
            $table->string('category', 32)->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('source');
            // One row per real-world payment or bill payment, never two.
            $table->string('source_key')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('entry_date');
            $table->index(['kind', 'entry_date']);
        });

        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('status', 16)->default('open');
            $table->string('severity', 16)->default('medium');
            $table->string('title');
            $table->text('summary')->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('source');
            $table->decimal('value', 12, 2)->nullable();
            $table->integer('relationship_delta')->default(0);
            $table->json('options');
            $table->string('chosen_option', 40)->nullable();
            $table->timestamp('snoozed_until')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
        });

        Schema::create('game_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_event_id')->constrained('game_events')->cascadeOnDelete();
            $table->string('option_key', 40);
            $table->string('kind', 24);
            $table->string('status', 16)->default('draft');
            $table->string('to_email')->nullable();
            $table->string('to_name')->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->json('ai_meta')->nullable();
            $table->integer('points')->default(0);
            $table->integer('relationship_delta')->default(0);
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('performed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['status', 'kind']);
        });

        Schema::create('game_client_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('relationship_score')->default(60);
            $table->timestamp('last_contact_at')->nullable();
            $table->unsignedInteger('moves')->default(0);
            $table->unsignedInteger('goodwill_moves')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_client_stats');
        Schema::dropIfExists('game_actions');
        Schema::dropIfExists('game_events');
        Schema::dropIfExists('game_ledger_entries');
        Schema::dropIfExists('game_states');
    }
};
