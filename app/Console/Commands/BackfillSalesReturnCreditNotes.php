<?php

namespace App\Console\Commands;

use App\Actions\Inventory\PostSalesReturnCreditNote;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Console\Command;

class BackfillSalesReturnCreditNotes extends Command
{
    protected $signature = 'credit-notes:backfill-sales-returns';

    protected $description = 'Create missing credit notes for posted sales returns without changing stock or invoice balances';

    public function handle(PostSalesReturnCreditNote $postCreditNote): int
    {
        $count = 0;
        PurchaseDocument::query()->where('module', 'sales-return')->where('status', 'posted')->whereNull('credit_note_id')
            ->with('creator')->chunkById(100, function ($returns) use ($postCreditNote, &$count): void {
                foreach ($returns as $salesReturn) {
                    $actor = User::query()->find((int) ($salesReturn->data['posted_by'] ?? $salesReturn->created_by)) ?? $salesReturn->creator;
                    $postCreditNote->execute($actor, $salesReturn);
                    $count++;
                }
            });
        $this->info('Credit notes linked to '.$count.' sales return(s). Existing stock and balances retained.');

        return self::SUCCESS;
    }
}
