<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('billing_type', 30)->default('hourly')->after('code'); // hourly | monthly_hours | fixed_cost
            $table->decimal('monthly_hours', 8, 2)->nullable()->after('hourly_rate'); // included hours per month
            $table->decimal('monthly_fee', 12, 2)->nullable()->after('monthly_hours'); // fixed monthly retainer fee
            $table->decimal('fixed_cost', 12, 2)->nullable()->after('monthly_fee'); // total project budget for fixed cost
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['billing_type', 'monthly_hours', 'monthly_fee', 'fixed_cost']);
        });
    }
};
