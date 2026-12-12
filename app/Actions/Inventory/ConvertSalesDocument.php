<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\Invoice;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConvertSalesDocument
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, PurchaseDocument $document, array $data): Invoice
    {
        abort_unless(in_array($document->module, ['estimate-quotation', 'delivery-challan'], true) && $actor->hasModulePermission($document->module, 'edit') && $actor->hasModulePermission('sales-invoice', 'create'), 403);

        return DB::transaction(function () use ($actor, $document, $data): Invoice {
            $doc = PurchaseDocument::query()->visibleTo($actor)->lockForUpdate()->findOrFail($document->id);
            if ($doc->status === 'converted') {
                return $doc->invoice()->sole();
            }
            if ($doc->status !== 'draft' || $doc->revision !== (int) ($data['revision'] ?? 0)) {
                throw ValidationException::withMessages(['revision' => 'This document changed. Reload conversion before continuing.']);
            }
            if (Invoice::query()->where('submission_token', $doc->submission_token)->exists()) {
                throw ValidationException::withMessages(['document' => 'An invoice already uses this token. Conversion was not posted.']);
            }
            $saved = $doc->data;
            if ((int) $data['party_id'] !== $doc->party_id || count($data['lines']) !== count($saved['lines'])) {
                throw ValidationException::withMessages(['lines' => 'Retain the saved party and items. Edit the document first to change them.']);
            }
            $lines = [];
            foreach ($saved['lines'] as $index => $line) {
                $actual = $data['lines'][$index];
                if ((int) $line['item_id'] !== (int) $actual['item_id'] || $line['item_type'] !== $actual['item_type'] || (int) $line['quantity'] !== (int) $actual['quantity']) {
                    throw ValidationException::withMessages(['lines' => 'Conversion must retain each saved item, type and quantity. Edit the document first.']);
                }
                $lines[] = $line + ['stock_unit_ids' => $actual['stock_unit_ids'] ?? []];
            }
            $input = array_replace($saved, ['lines' => $lines, 'party_id' => $doc->party_id, 'submission_token' => $doc->submission_token, 'payment_type' => 'credit', 'invoice_date' => $data['invoice_date'], 'due_date' => $data['due_date'] ?? null]);
            $invoice = app(PostInvoice::class)->execute($actor, 'sales-invoice', $input, $doc->creator, $doc->id);
            if ($invoice->source_document_id !== null && $invoice->source_document_id !== $doc->id) {
                throw ValidationException::withMessages(['document' => 'This document token is already attached to another invoice.']);
            }
            $invoice->update(['source_document_id' => $doc->id, 'company_snapshot' => $doc->company_snapshot, 'attachments' => $saved['files'] ?? []]);
            $doc->update(['status' => 'converted', 'invoice_id' => $invoice->id, 'revision' => $doc->revision + 1, 'data' => $saved + ['converted_by' => $actor->id, 'converted_by_name' => $actor->name, 'converted_at' => now()->toIso8601String()]]);
            Activity::record($actor, 'Converted sales document', $doc, null, ['invoice_id' => $invoice->id, 'owner_id' => $doc->created_by, 'number' => $invoice->number]);

            return $invoice;
        }, 3);
    }
}
