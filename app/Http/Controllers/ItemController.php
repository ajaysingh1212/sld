<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\RecordStockMovement;
use App\DataTable;
use App\Enums\ItemType;
use App\Http\Requests\SaveItemRequest;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Item;
use App\Models\UserGroup;
use App\ModuleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ItemController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canAccessModule('items'), 403);
        $canView = $user->hasModulePermission('items', 'view');
        if (! $canView && ! $user->hasModulePermission('items', 'edit') && ! $user->hasModulePermission('items', 'delete')) {
            return redirect()->route('workspace.create', 'items');
        }
        $filters = DataTable::filters($request, $canView ? ['name', 'reference', 'record_date', 'status', 'total_paise', 'created_at'] : ['name', 'reference']);
        $request->validate(['item_type' => ['nullable', Rule::enum(ItemType::class)]]);
        $query = BusinessRecord::query()->visibleTo($user)->where('module', 'items')->with(['itemProfile', 'group']);
        $query->when($filters['search'], fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('reference', 'like', '%'.$search.'%')->orWhereHas('itemProfile', fn (Builder $items) => $items->where('code', 'like', '%'.$search.'%'))));
        if ($canView && $request->filled('item_type')) {
            $query->whereHas('stockUnits', fn (Builder $units) => $units->where('item_type', $request->string('item_type')->toString()));
        }

        return view('items.index', ['title' => 'Items', 'module' => 'items', 'canView' => $canView, 'filters' => $filters, 'types' => ItemType::options(),
            'records' => $query->orderBy($filters['sort'], $filters['direction'])->orderBy('id')->paginate($filters['per_page'])->withQueryString()]);
    }

    public function types(Request $request): View
    {
        abort_unless($request->user()->canAccessModule('item-types'), 403);

        return view('items.types', ['title' => 'Item types', 'module' => 'item-types', 'types' => ItemType::options()]);
    }

    public function create(Request $request): View
    {
        $this->authorizeAction($request, 'create');

        return $this->form($request, new BusinessRecord);
    }

    public function edit(Request $request, int $record): View
    {
        $this->authorizeAction($request, 'edit');

        return $this->form($request, $this->findRecord($request, $record));
    }

    public function show(Request $request, int $record): View
    {
        $this->authorizeAction($request, 'view');
        $entry = $this->findRecord($request, $record)->load(['itemProfile', 'creator', 'group']);

        return view('items.show', ['title' => $entry->name, 'module' => 'items', 'record' => $entry]);
    }

    public function stockOptions(Request $request, int $record): JsonResponse
    {
        $data = $request->validate(['context' => ['required', Rule::in(array_keys(ModuleCatalog::stockDirections()))], 'search' => ['nullable', 'string', 'max:100']]);
        abort_unless($request->user()->hasModulePermission($data['context'], 'create') || $request->user()->hasModulePermission($data['context'], 'edit'), 403);
        $entry = $this->findRecord($request, $record);
        $status = $data['context'] === 'sales-return' ? 'out' : 'in_stock';
        $units = $entry->stockUnits()->heldBy($request->user())->where('status', $status)->whereDoesntHave('activationClaim')
            ->when($data['context'] === 'sales-return', fn (Builder $query) => $query->whereHas('movements', fn (Builder $movements) => $movements->whereHas('record', fn (Builder $records) => $records->where('module', 'sales-invoice'))))
            ->when($data['search'] ?? null, fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query->where('serial_number', 'like', '%'.$search.'%')->orWhere('rto_serial_number', 'like', '%'.$search.'%')))
            ->orderBy('serial_number')->limit(500)->get(['id', 'item_type', 'serial_number', 'rto_serial_number']);

        return response()->json($units);
    }

    public function store(SaveItemRequest $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function update(SaveItemRequest $request, int $record): RedirectResponse
    {
        return $this->save($request, $record);
    }

    public function destroy(Request $request, int $record): RedirectResponse
    {
        $this->authorizeAction($request, 'delete');
        DB::transaction(function () use ($request, $record): void {
            $entry = $this->findRecord($request, $record, true);
            if ($entry->stockUnits()->exists() || BusinessRecord::withTrashed()->where('item_id', $entry->id)->exists()) {
                throw ValidationException::withMessages(['record' => 'This item has stock history and cannot be deleted.']);
            }
            $before = $entry->toArray();
            $entry->delete();
            Activity::record($request->user(), 'Deleted', $entry, $before);
        });

        return redirect()->route('workspace.index', 'items')->with('success', 'Item deleted.');
    }

    private function authorizeAction(Request $request, string $action): void
    {
        abort_unless($request->user()->hasModulePermission('items', $action), 403);
    }

    private function findRecord(Request $request, int $id, bool $lock = false): BusinessRecord
    {
        return BusinessRecord::query()->visibleTo($request->user())->where('module', 'items')->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function form(Request $request, BusinessRecord $record): View
    {
        $user = $request->user();

        return view('items.form', ['title' => $record->exists ? 'Edit item' : 'Create item', 'module' => 'items', 'record' => $record,
            'item' => $record->exists ? $record->itemProfile : new Item, 'types' => ItemType::options(),
            'groups' => ($user->isAdministrator() ? UserGroup::query() : $user->groups())->orderBy('name')->get()]);
    }

    private function save(SaveItemRequest $request, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $id, $data): void {
            $actor = $request->user();
            $record = $id ? $this->findRecord($request, $id, true) : new BusinessRecord;
            $before = $record->exists ? $record->load('itemProfile')->toArray() : null;
            $groupId = empty($data['user_group_id']) ? null : (int) $data['user_group_id'];
            if ($groupId && ! $actor->isAdministrator()) {
                abort_unless($actor->groups()->whereKey($groupId)->exists(), 403);
            }
            if ($record->exists && $record->user_group_id !== $groupId) {
                abort_unless($actor->isAdministrator() || $record->created_by === $actor->id, 403);
                if (BusinessRecord::withTrashed()->where('item_id', $record->id)->exists()) {
                    throw ValidationException::withMessages(['user_group_id' => 'Sharing cannot change while this item has stock or transaction history.']);
                }
            }
            $code = $record->exists ? $record->itemProfile->code : Item::generateCode();
            $record->forceFill(['module' => 'items', 'name' => $data['name'], 'reference' => $record->exists ? $record->reference : $code,
                'record_date' => $record->record_date ?? today(), 'status' => 'posted', 'created_by' => $record->created_by ?? $actor->id,
                'updated_by' => $actor->id, 'user_group_id' => $groupId, 'notes' => $data['notes'] ?? null])->save();
            $profile = $record->itemProfile()->sole();
            $prices = [];
            foreach (['purchase_gst', 'purchase_cash', 'sales_gst', 'sales_cash'] as $field) {
                $prices[$field.'_paise'] = array_key_exists($field, $data) ? (int) round((float) ($data[$field] ?? 0) * 100) : ($profile->{$field.'_paise'} ?? 0);
            }
            $profile->fill($prices + ['code' => $code, 'serial_tracking' => $id ? $profile->serial_tracking : true,
                'brand' => $data['brand'] ?? $profile->brand, 'model_number' => $data['model_number'] ?? $profile->model_number, 'hsn' => $data['hsn'] ?? $profile->hsn,
                'purchase_total_paise' => $prices['purchase_gst_paise'] + $prices['purchase_cash_paise'],
                'sales_total_paise' => $prices['sales_gst_paise'] + $prices['sales_cash_paise']])->save();
            if (! $id && (int) ($data['opening_quantity'] ?? 0) > 0) {
                $quantity = (int) $data['opening_quantity'];
                $opening = BusinessRecord::query()->create([
                    'module' => 'opening-stock', 'name' => 'Opening stock · '.$record->name, 'reference' => $code.'-OPEN',
                    'record_date' => $data['opening_date'], 'status' => 'posted', 'created_by' => $actor->id, 'updated_by' => $actor->id,
                    'user_group_id' => $groupId, 'item_id' => $record->id, 'quantity' => $quantity,
                    'rate_paise' => $profile->purchase_total_paise, 'total_paise' => $quantity * $profile->purchase_total_paise,
                ]);
                app(RecordStockMovement::class)->execute($opening, $profile, $data['opening_units']);
                Activity::record($actor, 'Opening stock posted', $opening, null, $opening->load('stockMovements.unit')->toArray());
            }
            Activity::record($actor, $id ? 'Updated' : 'Created', $record, $before, $record->load('itemProfile')->toArray());
        }, 3);

        return redirect()->route('workspace.index', 'items')->with('success', 'Item saved. Opening serials and stock valuation have been recorded.');
    }
}
