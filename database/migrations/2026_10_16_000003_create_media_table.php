<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Images in public/uploads (logos, signatures, stamps) managed from the Media page.
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();            // uploads/<file>
            $table->string('original_name');
            $table->string('label')->nullable();          // friendly name shown in the library
            $table->string('mime', 50);
            $table->unsignedInteger('size')->default(0);  // bytes
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
