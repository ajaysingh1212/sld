<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PostSalesReturnCreditNote
{
    public function execute(User $actor, PurchaseDocument $salesReturn): BusinessRecord
    {
        return DB::transaction(function () use ($actor, $salesReturn): BusinessRecord {
            $salesReturn = PurchaseDocument::query()->where('module', 'sales-return')->where('status', 'posted')
                ->lockForUpdate()->findOrFail($salesReturn->id);
            if ($salesReturn->credit_note_id !== null) {
                return $salesReturn->creditNote()->firstOrFail();
            }
            $quantity = (int) array_sum(array_column($salesReturn->data['lines'], 'quantity'));
            $creditNote = BusinessRecord::query()->create([
                'module' => 'credit-notes', 'name' => 'CN-SR-'.str_pad((string) $salesReturn->id, 8, '0', STR_PAD_LEFT),
                'reference' => $salesReturn->invoice->number, 'record_date' => $salesReturn->document_date, 'status' => 'posted',
                'created_by' => $salesReturn->created_by, 'updated_by' => $actor->id, 'user_group_id' => $salesReturn->user_group_id,
                'party_id' => $salesReturn->party_id, 'quantity' => $quantity, 'total_paise' => $salesReturn->total_paise,
                'rate_paise' => intdiv($salesReturn->total_paise, max(1, $quantity)), 'notes' => $salesReturn->data['notes'] ?? null,
            ]);
            $salesReturn->update(['credit_note_id' => $creditNote->id]);
            Activity::record($actor, 'Sales return credit note posted', $creditNote, null, [
                'sales_return_id' => $salesReturn->id, 'invoice_id' => $salesReturn->invoice_id, 'credit_paise' => $salesReturn->total_paise,
            ]);

            return $creditNote;
        }, 3);
    }
}
