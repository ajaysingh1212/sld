<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_return_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_document_id')->constrained()->restrictOnDelete();
            $table->foreignId('allocation_id')->unique()->constrained('invoice_stock_allocations')->restrictOnDelete();
            $table->foreignId('stock_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('outbound_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('inbound_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('restored_movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->unsignedBigInteger('taxable_paise');
            $table->unsignedBigInteger('tax_paise');
            $table->unsignedBigInteger('cash_paise');
            $table->unsignedBigInteger('discount_paise');
            $table->unsignedBigInteger('total_paise');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_return_units');
    }
};
