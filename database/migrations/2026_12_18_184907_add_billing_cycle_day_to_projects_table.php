<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Day of the month each billing period starts on. 1 means calendar months; 24 means 24th to 23rd.
     * Existing projects get 1, so their bills keep running from the 1st to the end of the month.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedTinyInteger('billing_cycle_day')->default(1)->after('rounding_minutes');
        });
    }

    /** Drops only this setting. Time entries and invoices are not touched. */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('billing_cycle_day');
        });
    }
};
