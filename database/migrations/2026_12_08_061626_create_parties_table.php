<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_record_id')->unique()->constrained('business_records')->restrictOnDelete();
            $table->foreignId('party_group_id')->nullable()->constrained('business_records')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('type')->default('buyer')->index();
            $table->string('name', 180);
            $table->string('reference', 100)->nullable();
            $table->string('contact_person', 180)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('alternate_phone', 20)->nullable();
            $table->string('contact_email')->nullable();
            $table->string('business_type', 50)->nullable();
            $table->string('address_line_1')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('state', 50)->default('Bihar');
            $table->string('district', 100)->nullable()->index();
            $table->string('city', 150)->nullable()->index();
            $table->string('pincode', 6)->nullable();
            $table->text('shipping_address')->nullable();
            $table->string('gst_registration', 30)->default('unregistered');
            $table->string('gstin', 15)->nullable();
            $table->string('pan', 10)->nullable();
            $table->string('bank_name', 150)->nullable();
            $table->string('account_holder', 180)->nullable();
            $table->string('account_number', 30)->nullable();
            $table->string('ifsc', 11)->nullable();
            $table->string('bank_branch', 150)->nullable();
            $table->unsignedBigInteger('opening_balance_paise')->default(0);
            $table->string('opening_balance_type', 10)->default('receivable');
            $table->date('opening_balance_date')->nullable();
            $table->unsignedBigInteger('credit_limit_paise')->default(0);
            $table->unsignedInteger('credit_days')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('business_records')->where('module', 'parties')->orderBy('id')->chunkById(200, function ($records): void {
            foreach ($records as $record) {
                DB::table('parties')->insert([
                    'business_record_id' => $record->id, 'name' => $record->name, 'reference' => $record->reference,
                    'notes' => $record->notes, 'created_at' => $record->created_at, 'updated_at' => $record->updated_at,
                    'deleted_at' => $record->deleted_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
    }
};
