<?php

namespace App\Http\Controllers;

use App\DataTable;
use App\Models\BusinessRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CreditNoteController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule('credit-notes'), 403);
        if (! $request->user()->hasModulePermission('credit-notes', 'view')) {
            return app(WorkspaceController::class)->index($request, 'credit-notes');
        }
        $filters = DataTable::filters($request, ['record_date', 'name', 'total_paise'], 'record_date', 'desc');
        $dates = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $query = BusinessRecord::query()->visibleTo($request->user())->where('module', 'credit-notes')->with(['party', 'creator', 'salesReturn.invoice']);
        $query->when($dates['from'] ?? null, fn ($q, $date) => $q->whereDate('record_date', '>=', $date))
            ->when($dates['to'] ?? null, fn ($q, $date) => $q->whereDate('record_date', '<=', $date));
        if ($filters['search']) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%')->orWhere('reference', 'like', '%'.$filters['search'].'%')
                ->orWhereHas('party', fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%'))
                ->orWhereHas('salesReturn', fn ($q) => $q->where('number', 'like', '%'.$filters['search'].'%')));
        }

        return view('credit-notes.index', ['title' => 'Credit notes', 'filters' => $filters,
            'creditNotes' => $query->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString()]);
    }

    public function show(Request $request, int $record): View
    {
        abort_unless($request->user()->hasModulePermission('credit-notes', 'view'), 403);
        $creditNote = BusinessRecord::query()->visibleTo($request->user())->where('module', 'credit-notes')
            ->with(['party.partyProfile', 'creator', 'salesReturn.invoice', 'salesReturn.creator'])->findOrFail($record);
        if ($creditNote->salesReturn === null) {
            return app(WorkspaceController::class)->show($request, 'credit-notes', $record);
        }

        return view('credit-notes.show', ['title' => $creditNote->name, 'creditNote' => $creditNote, 'document' => $creditNote->salesReturn]);
    }
}
