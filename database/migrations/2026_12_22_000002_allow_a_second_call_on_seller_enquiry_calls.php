<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A seller who did not pick up may be rung once more. Each call keeps its own
 * row, and the invitation is unique per attempt, so overlapping scheduler runs
 * still cannot place the same call twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_enquiry_calls', function (Blueprint $table) {
            $table->unsignedTinyInteger('attempt_no')->default(1)->after('seller_product_enquiry_id');
            $table->unique(['seller_product_enquiry_id', 'attempt_no'], 'seller_enquiry_calls_attempt_unique');
        });
        Schema::table('seller_enquiry_calls', function (Blueprint $table) {
            $table->dropUnique(['seller_product_enquiry_id']);
        });
    }

    public function down(): void
    {
        // Refuses, before changing anything, while second calls are on record.
        Schema::table('seller_enquiry_calls', function (Blueprint $table) {
            $table->unique('seller_product_enquiry_id');
        });
        Schema::table('seller_enquiry_calls', function (Blueprint $table) {
            $table->dropUnique('seller_enquiry_calls_attempt_unique');
            $table->dropColumn('attempt_no');
        });
    }
};
