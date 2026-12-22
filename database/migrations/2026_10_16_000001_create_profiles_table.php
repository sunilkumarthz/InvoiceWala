<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A "profile" is a business / person who issues invoices (Billed by).
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->default('India');
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 15)->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->text('bank_details')->nullable();
            $table->text('default_notes')->nullable();
            $table->text('default_terms')->nullable();
            $table->string('jurisdiction')->nullable();
            $table->string('number_format')->default('INV-{NNN}');
            $table->unsignedInteger('next_number')->default(1);
            $table->string('default_template')->default('modern');
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->default('India');
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 15)->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->string('type')->default('invoice');      // invoice | proforma | tax_invoice
            $table->string('title');                          // printed heading
            $table->string('template')->default('modern');   // modern | classic
            $table->string('number');
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->string('po_number')->nullable();
            $table->boolean('is_gst')->default(false);
            $table->string('place_of_supply')->nullable();
            $table->string('tax_type')->default('none');     // none | igst | cgst_sgst
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('cgst_total', 14, 2)->default(0);
            $table->decimal('sgst_total', 14, 2)->default(0);
            $table->decimal('igst_total', 14, 2)->default(0);
            $table->decimal('cess_total', 14, 2)->default(0);
            $table->decimal('round_off', 8, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->text('bank_details')->nullable();
            $table->boolean('show_signature')->default(true);
            $table->json('seller')->nullable();   // snapshot of profile at save time
            $table->json('buyer')->nullable();    // snapshot of client at save time
            $table->string('status')->default('draft'); // draft | sent | paid | cancelled
            $table->date('paid_at')->nullable();
            $table->foreignId('converted_from_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamps();

            $table->unique(['profile_id', 'type', 'number']);
            $table->index(['invoice_date', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort')->default(0);
            $table->text('description');
            $table->string('hsn_sac', 20)->nullable();
            $table->decimal('qty', 12, 2)->default(1);
            $table->string('unit', 20)->nullable();
            $table->decimal('rate', 14, 2)->default(0);
            $table->decimal('amount', 14, 2)->default(0);     // qty * rate (taxable)
            $table->decimal('gst_rate', 5, 2)->default(0);
            $table->decimal('cgst', 14, 2)->default(0);
            $table->decimal('sgst', 14, 2)->default(0);
            $table->decimal('igst', 14, 2)->default(0);
            $table->decimal('cess_rate', 5, 2)->default(0);
            $table->decimal('cess', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('profiles');
    }
};
