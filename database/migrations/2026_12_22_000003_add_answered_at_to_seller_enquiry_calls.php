<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When the seller picked up, as reported by the agent while the call is on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_enquiry_calls', function (Blueprint $table) {
            $table->timestamp('answered_at')->nullable()->after('placed_at');
        });
    }

    public function down(): void
    {
        Schema::table('seller_enquiry_calls', function (Blueprint $table) {
            $table->dropColumn('answered_at');
        });
    }
};
