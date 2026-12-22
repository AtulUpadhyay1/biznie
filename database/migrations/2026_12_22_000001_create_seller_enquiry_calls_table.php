<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One AI phone call to a seller who has not priced an RFQ.
 *
 * A row is claimed *before* the call is placed and the invitation is unique,
 * so two overlapping scheduler runs can never ring the same seller twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_enquiry_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_product_enquiry_id')->unique();
            $table->unsignedBigInteger('product_enquiry_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('phone', 20);
            // dialing | placed | connected | no_answer | busy | failed
            $table->string('status', 20)->default('dialing')->index();
            // The provider's id for the call; what a result is matched on.
            $table->string('attempt_id', 100)->nullable()->unique();
            $table->string('interaction_id', 120)->nullable();
            // Echoed back by the provider, so a forged webhook cannot set a price.
            $table->string('webhook_token', 64);
            // The base price the seller confirmed on the call.
            $table->decimal('base_price', 15, 2)->nullable();
            $table->timestamp('price_applied_at')->nullable();
            // Why there is no price on the board, in words the admin can read.
            $table->string('note', 500)->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->json('transcript')->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_enquiry_calls');
    }
};
