<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostInvoicePayment
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, string $module, array $data): InvoicePayment
    {
        return DB::transaction(function () use ($actor, $module, $data): InvoicePayment {
            $previous = InvoicePayment::query()->where('submission_token', $data['submission_token'])->first();
            if ($previous) {
                abort_unless($previous->created_by === $actor->id, 403);

                return $previous;
            }
            $invoice = Invoice::query()->visibleTo($actor)->whereKey($data['invoice_id'])->lockForUpdate()->firstOrFail();
            $retried = InvoicePayment::query()->where('submission_token', $data['submission_token'])->first();
            if ($retried) {
                abort_unless($retried->created_by === $actor->id, 403);

                return $retried;
            }
            if ($invoice->party_id !== (int) $data['party_id'] || $invoice->kind !== ($module === 'payout' ? 'purchase' : 'sale')) {
                throw ValidationException::withMessages(['invoice_id' => 'Select an eligible invoice belonging to the selected party and payment direction.']);
            }
            $amount = InvoiceTotals::paise($data['amount']);
            if ($amount <= 0 || $amount > $invoice->outstanding()) {
                throw ValidationException::withMessages(['amount' => 'Amount must be positive and cannot exceed the invoice outstanding balance.']);
            }
            if ($data['payment_date'] < $invoice->invoice_date->format('Y-m-d')) {
                throw ValidationException::withMessages(['payment_date' => 'Payment cannot be dated before the invoice.']);
            }
            $bank = BankAccount::query()->visibleTo($actor)->whereKey($data['bank_account_id'])->lockForUpdate()->firstOrFail();
            if ($bank->record->user_group_id !== $invoice->user_group_id || (! $invoice->user_group_id && $bank->record->created_by !== $invoice->created_by)) {
                throw ValidationException::withMessages(['bank_account_id' => 'Select a bank or cash account with the same owner and sharing group as the invoice.']);
            }
            $delta = $module === 'payout' ? -$amount : $amount;
            if (! $bank->allow_overdraft && $bank->balance_paise + $delta < 0) {
                throw ValidationException::withMessages(['bank_account_id' => 'Insufficient available bank balance.']);
            }
            $number = ($module === 'payout' ? 'PO-' : 'PR-').strtoupper(Str::random(12));
            $record = BusinessRecord::query()->create(['module' => $module, 'name' => $number.' · '.$invoice->number, 'reference' => $number, 'record_date' => $data['payment_date'], 'status' => 'posted', 'created_by' => $actor->id, 'updated_by' => $actor->id, 'user_group_id' => $invoice->user_group_id, 'party_id' => $invoice->party_id, 'quantity' => 1, 'rate_paise' => $amount, 'total_paise' => $amount, 'notes' => $data['notes'] ?? null]);
            $payment = InvoicePayment::query()->create(['number' => $number, 'submission_token' => $data['submission_token'], 'invoice_id' => $invoice->id, 'bank_account_id' => $bank->id, 'created_by' => $actor->id, 'business_record_id' => $record->id, 'amount_paise' => $amount, 'payment_date' => $data['payment_date'], 'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null]);
            $invoice->increment('paid_paise', $amount);
            $bank->increment('balance_paise', $delta);
            BankEntry::query()->create(['bank_account_id' => $bank->id, 'invoice_payment_id' => $payment->id, 'created_by' => $actor->id, 'amount_paise' => $delta, 'balance_after_paise' => $bank->balance_paise, 'entry_date' => $data['payment_date']]);
            BusinessRecord::query()->create(['module' => 'bank-transactions', 'name' => $bank->record->name.' · '.$number, 'reference' => $number, 'record_date' => $data['payment_date'], 'status' => 'posted', 'created_by' => $actor->id, 'updated_by' => $actor->id, 'user_group_id' => $invoice->user_group_id, 'party_id' => $invoice->party_id, 'rate_paise' => $amount, 'total_paise' => $amount, 'notes' => ($delta > 0 ? 'Credit' : 'Debit').' · '.$invoice->number]);
            Activity::record($actor, 'Invoice payment posted', $record, null, ['invoice_id' => $invoice->id, 'bank_id' => $bank->id, 'amount_paise' => $amount, 'balance_after_paise' => $bank->balance_paise]);

            return $payment;
        }, 3);
    }
}
