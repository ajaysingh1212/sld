<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\PostStockOut;
use App\DataTable;
use App\Enums\ItemType;
use App\Http\Requests\StoreStockOutRequest;
use App\Models\BusinessRecord;
use App\Models\StockOut;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StockOutController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule('special-stocks-out'), 403);
        if (! $request->user()->hasModulePermission('special-stocks-out', 'view')) {
            return redirect()->route('stock-outs.create');
        }
        $filters = DataTable::filters($request, ['number', 'stock_out_date', 'quantity', 'created_at'], 'stock_out_date', 'desc');
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $entries = StockOut::query()->visibleTo($request->user())
            ->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('stock_out_date', '>=', $date))
            ->when($data['to'] ?? null, fn ($query, $date) => $query->whereDate('stock_out_date', '<=', $date))
            ->when($filters['search'], fn ($query, $search) => $query->where(fn ($query) => $query->where('number', 'like', '%'.$search.'%')->orWhere('data', 'like', '%'.$search.'%')))
            ->with('creator')->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString();

        return view('inventory.stock-outs', ['title' => 'Special stocks out', 'entries' => $entries, 'filters' => $filters]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('special-stocks-out', 'create'), 403);
        $stock = StockUnit::query()->heldBy($request->user())->available()->get(['item_id', 'item_type']);
        $items = BusinessRecord::query()->whereIn('id', $stock->pluck('item_id'))->with('itemProfile')->orderBy('name')->get();

        return view('inventory.stock-out-form', [
            'title' => 'Special stock out', 'items' => $items, 'types' => ItemType::options(), 'token' => old('submission_token', (string) Str::uuid()),
            'stockCounts' => $stock->groupBy('item_id')->map(fn ($units) => $units->countBy(fn ($unit) => $unit->item_type->value)->all())->all(),
        ]);
    }

    public function serials(Request $request, int $record): JsonResponse
    {
        abort_unless($request->user()->hasModulePermission('special-stocks-out', 'create'), 403);

        return $this->availableSerials($request, $request->user(), $record);
    }

    public function availableSerials(Request $request, User $owner, int $record): JsonResponse
    {
        $data = $request->validate(['item_type' => ['required', 'in:fuel,electric,cng'], 'search' => ['nullable', 'string', 'max:100']]);
        $units = StockUnit::query()->heldBy($owner)->available()->where('item_id', $record)->where('item_type', $data['item_type'])
            ->when($data['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('serial_number', 'like', '%'.$search.'%')->orWhere('rto_serial_number', 'like', '%'.$search.'%')))
            ->orderBy('serial_number')->limit(500)->get(['id', 'serial_number', 'rto_serial_number']);

        return response()->json($units);
    }

    public function store(StoreStockOutRequest $request): RedirectResponse
    {
        $entry = app(PostStockOut::class)->execute($request->user(), $request->stockOutData());

        return redirect()->to($request->user()->hasModulePermission('special-stocks-out', 'view') ? route('stock-outs.show', $entry->id) : route('stock-outs.create'))->with('success', 'Selected serials removed from current stock. Actor and serial history saved.');
    }

    public function show(Request $request, int $stockOut): View
    {
        abort_unless($request->user()->hasModulePermission('special-stocks-out', 'view'), 403);
        $entry = StockOut::query()->visibleTo($request->user())->with('creator')->findOrFail($stockOut);

        return view('inventory.stock-out-show', ['title' => $entry->number, 'entry' => $entry]);
    }
}
