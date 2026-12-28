<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A misspelt `onDete` left the shop purchases without any delete rule, so a buyer could not be deleted. A payment in
 * real money stays for the accounts and for refunds, without its buyer. `shop_item_id` has the same mistake and keeps it
 * on purpose: it is what stops an admin from deleting an item someone bought.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_sale', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /** `payments.user_id` stays nullable: payments of deleted players have no buyer to give back. */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('user_sale', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users');
        });
    }
};
