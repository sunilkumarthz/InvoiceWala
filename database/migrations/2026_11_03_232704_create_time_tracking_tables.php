<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Work done for a client. Time is tracked against a project and billed at its hourly rate.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('profile_id')->nullable()->constrained()->nullOnDelete(); // business that bills this work
            $table->string('name');
            $table->string('code', 30)->nullable();
            $table->decimal('hourly_rate', 12, 2)->default(0);
            $table->boolean('billable')->default(true);                   // default for new time entries
            $table->unsignedSmallInteger('rounding_minutes')->default(0); // each entry is rounded up to this when billed
            $table->decimal('budget_hours', 10, 2)->nullable();
            $table->string('status', 20)->default('active');              // active | archived
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        // One block of tracked time. The uuid is created by the client (desktop app or web form)
        // so the same entry can be sent again after a lost connection without creating a duplicate.
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('task');
            $table->text('notes')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();                     // null while the timer is running
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->boolean('billable')->default(true);
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('web');                 // web | desktop
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'started_at']);
            $table->index('started_at');
            $table->index('updated_at');
        });

        // Tokens that let the desktop timer call the API. Only a SHA-256 hash is stored.
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('projects');
    }
};
