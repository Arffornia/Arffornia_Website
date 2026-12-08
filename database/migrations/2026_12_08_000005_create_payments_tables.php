<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec 027 real-money purchases through Stripe Checkout, and the webhook event log used to drop duplicates. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('product', 32);
            $table->string('stripe_checkout_session_id', 255)->nullable()->unique();
            $table->string('stripe_payment_intent_id', 255)->nullable()->index();
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3);
            $table->unsignedInteger('arffs');
            $table->string('status', 16)->default('created');
            $table->unsignedInteger('amount_refunded_cents')->default(0);
            $table->timestamp('withdrawal_waiver_at')->nullable();
            $table->boolean('tos_accepted')->default(false);
            $table->foreignId('pending_reward_id')->nullable()->constrained('pending_rewards')->nullOnDelete();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->string('closed_dispute_id', 255)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('stripe_events', function (Blueprint $table) {
            $table->string('id', 255)->primary();
            $table->string('type', 64);
            $table->timestamp('processed_at')->useCurrent();
        });

        Schema::table('users', function (Blueprint $table) {
            // An open payment dispute locks the shop (spec 027), never the game
            $table->timestamp('shop_locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('shop_locked_at');
        });
        Schema::dropIfExists('stripe_events');
        Schema::dropIfExists('payments');
    }
};
