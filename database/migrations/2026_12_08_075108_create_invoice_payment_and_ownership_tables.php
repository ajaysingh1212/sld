<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();
            $table->uuid('submission_token')->unique();
            $table->string('kind', 20)->index();
            $table->string('status', 20)->default('posted');
            $table->foreignId('party_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('invoice_date')->index();
            $table->string('supplier_bill_number', 100)->nullable();
            $table->string('payment_type', 20)->default('credit');
            $table->foreignId('cost_center_id')->nullable()->constrained('business_records')->restrictOnDelete();
            $table->foreignId('sub_cost_center_id')->nullable()->constrained('business_records')->restrictOnDelete();
            $table->string('docket', 100)->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('e_bill', 100)->nullable();
            $table->unsignedBigInteger('taxable_paise');
            $table->unsignedBigInteger('tax_paise');
            $table->unsignedBigInteger('cash_paise');
            $table->unsignedBigInteger('discount_paise');
            $table->unsignedBigInteger('overall_discount_paise')->default(0);
            $table->unsignedBigInteger('total_paise');
            $table->unsignedBigInteger('paid_paise')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['party_id', 'kind', 'status']);
        });
        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('business_record_id')->unique()->constrained('business_records')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('business_records')->restrictOnDelete();
            $table->string('item_name');
            $table->string('item_type', 20);
            $table->string('description', 500)->nullable();
            $table->string('unit', 30)->default('pcs');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('gst_unit_paise');
            $table->unsignedBigInteger('cash_unit_paise');
            $table->unsignedInteger('tax_basis_points')->default(1800);
            $table->string('discount_mode', 20)->default('percent');
            $table->decimal('discount_value', 14, 2)->default(0);
            $table->unsignedBigInteger('discount_paise');
            $table->unsignedBigInteger('taxable_paise');
            $table->unsignedBigInteger('tax_paise');
            $table->unsignedBigInteger('cash_paise');
            $table->unsignedBigInteger('total_paise');
            $table->timestamps();
        });
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_record_id')->unique()->constrained('business_records')->restrictOnDelete();
            $table->string('account_number', 40)->nullable();
            $table->string('ifsc', 11)->nullable();
            $table->bigInteger('opening_balance_paise')->default(0);
            $table->bigInteger('balance_paise')->default(0);
            $table->boolean('allow_overdraft')->default(false);
            $table->timestamps();
        });
        Schema::create('invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();
            $table->uuid('submission_token')->unique();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('business_record_id')->unique()->constrained('business_records')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->date('payment_date')->index();
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('bank_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_payment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->bigInteger('amount_paise');
            $table->bigInteger('balance_after_paise');
            $table->date('entry_date')->index();
            $table->timestamps();
        });
        Schema::table('stock_units', function (Blueprint $table): void {
            $table->foreignId('holder_party_id')->nullable()->constrained('business_records')->restrictOnDelete();
            $table->index(['holder_party_id', 'status']);
        });
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->foreignId('holder_party_id')->nullable()->constrained('business_records')->restrictOnDelete();
        });
        DB::table('business_records')->where('module', 'bank-accounts')->orderBy('id')->chunkById(100, function ($records): void {
            foreach ($records as $record) {
                DB::table('bank_accounts')->insert(['business_record_id' => $record->id, 'opening_balance_paise' => $record->rate_paise, 'balance_paise' => $record->rate_paise, 'created_at' => $record->created_at, 'updated_at' => $record->updated_at]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropConstrainedForeignId('holder_party_id'));
        Schema::table('stock_units', function (Blueprint $table): void {
            $table->dropIndex(['holder_party_id', 'status']);
            $table->dropConstrainedForeignId('holder_party_id');
        });
        Schema::dropIfExists('bank_entries');
        Schema::dropIfExists('invoice_payments');
        Schema::dropIfExists('bank_accounts');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
