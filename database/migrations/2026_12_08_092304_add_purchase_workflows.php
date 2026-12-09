<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('company_profile')->nullable();
        });
        Schema::create('purchase_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('number')->unique();
            $table->uuid('submission_token')->unique();
            $table->string('module', 30)->index();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('document_date')->index();
            $table->json('data');
            $table->json('company_snapshot')->nullable();
            $table->unsignedBigInteger('total_paise');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('source_document_id')->nullable()->unique()->constrained('purchase_documents')->restrictOnDelete();
            $table->unsignedBigInteger('returned_paise')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->json('company_snapshot')->nullable();
            $table->json('attachments')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('source_document_id');
            $table->dropColumn(['returned_paise', 'revision', 'company_snapshot', 'attachments']);
        });
        Schema::dropIfExists('purchase_documents');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('company_profile'));
    }
};
