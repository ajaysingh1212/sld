<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\PostReplacement;
use App\Actions\Inventory\ReplacementSource;
use App\DataTable;
use App\Enums\ItemType;
use App\Http\Requests\SaveReplacementRequest;
use App\Models\Replacement;
use App\Models\StockUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReplacementController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule('replacement'), 403);
        if (! $request->user()->hasModulePermission('replacement', 'view')) {
            return redirect()->route('replacements.create');
        }

        return $this->register($request);
    }

    public function inventory(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('replacement-items', 'view'), 403);

        return $this->register($request, true);
    }

    private function register(Request $request, bool $inventory = false): View
    {
        $filters = DataTable::filters($request, ['number', 'replacement_date', 'sale_amount_paise', 'item_type'], 'replacement_date', 'desc');
        $data = $request->validate(['item_type' => ['nullable', Rule::enum(ItemType::class)], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $query = Replacement::query()->visibleTo($request->user())->with(['invoice', 'creator']);
        $query->when($data['item_type'] ?? null, fn ($q, $type) => $q->where('item_type', $type))
            ->when($data['from'] ?? null, fn ($q, $date) => $q->whereDate('replacement_date', '>=', $date))
            ->when($data['to'] ?? null, fn ($q, $date) => $q->whereDate('replacement_date', '<=', $date));
        if ($filters['search']) {
            $query->where(fn ($q) => $q->where('number', 'like', '%'.$filters['search'].'%')->orWhere('reason', 'like', '%'.$filters['search'].'%')
                ->orWhere('party_snapshot->name', 'like', '%'.$filters['search'].'%')->orWhere('old_snapshot->name', 'like', '%'.$filters['search'].'%')
                ->orWhereHas('oldUnit', fn ($u) => $u->where('serial_number', 'like', '%'.$filters['search'].'%')->orWhere('rto_serial_number', 'like', '%'.$filters['search'].'%'))
                ->orWhereHas('newUnit', fn ($u) => $u->where('serial_number', 'like', '%'.$filters['search'].'%')->orWhere('rto_serial_number', 'like', '%'.$filters['search'].'%')));
        }

        return view('replacements.index', ['title' => $inventory ? 'Replacement items' : 'Sales replacements', 'inventory' => $inventory,
            'filters' => $filters, 'types' => ItemType::options(),
            'replacements' => $query->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString()]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('replacement', 'create'), 403);

        return view('replacements.form', ['title' => 'New replacement', 'types' => ItemType::options(), 'token' => old('submission_token', (string) Str::uuid())]);
    }

    public function lookup(Request $request, ReplacementSource $source): JsonResponse
    {
        abort_unless($request->user()->hasModulePermission('replacement', 'create'), 403);
        $data = $request->validate(['item_type' => ['required', Rule::enum(ItemType::class)], 'serial' => ['required', 'string', 'max:100']]);
        $serial = strtoupper(trim($data['serial']));
        $unit = StockUnit::query()->where('item_type', $data['item_type'])->where(fn ($q) => $q->where('serial_number', $serial)->orWhere('rto_serial_number', $serial))->firstOrFail();

        return response()->json($source->resolve($request->user(), $unit)['details']);
    }

    public function stock(Request $request, ReplacementSource $source): JsonResponse
    {
        abort_unless($request->user()->hasModulePermission('replacement', 'create'), 403);
        $data = $request->validate(['item_type' => ['required', Rule::enum(ItemType::class)], 'search' => ['nullable', 'string', 'max:100'], 'verify_id' => ['nullable', 'integer']]);
        $query = StockUnit::query()->heldBy($request->user())->available()->where('item_type', $data['item_type'])->with('item.itemProfile');
        if (! empty($data['verify_id'])) {
            return response()->json($source->device($query->whereKey($data['verify_id'])->firstOrFail()));
        }
        $query->when($data['search'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('serial_number', 'like', '%'.$term.'%')
            ->orWhere('rto_serial_number', 'like', '%'.$term.'%')->orWhereHas('item', fn ($item) => $item->where('name', 'like', '%'.$term.'%'))));

        return response()->json(['count' => (clone $query)->count(), 'units' => $query->orderBy('serial_number')->limit(500)->get()->map(fn ($u) => $source->device($u))]);
    }

    public function store(SaveReplacementRequest $request, PostReplacement $post): RedirectResponse
    {
        $replacement = $post->execute($request->user(), $request->validated());
        $destination = $this->canView($request) ? redirect()->route('replacements.show', $replacement->id) : redirect()->route('replacements.create');

        return $destination->with('success', 'Replacement posted. The new serial is in party stock and the returned device is recorded in replacement inventory.');
    }

    public function show(Request $request, int $replacement): View
    {
        $entry = $this->find($request, $replacement)->load(['invoice', 'creator']);

        return view('replacements.show', ['title' => $entry->number, 'replacement' => $entry]);
    }

    public function entry(Request $request, int $record): RedirectResponse
    {
        abort_unless($this->canView($request), 403);
        $entry = Replacement::query()->visibleTo($request->user())->where('record_id', $record)->firstOrFail();

        return redirect()->route('replacements.show', $entry->id);
    }

    public function image(Request $request, int $replacement): StreamedResponse
    {
        $entry = $this->find($request, $replacement);
        abort_unless(Storage::disk('local')->exists($entry->image['path']), 404);

        return Storage::disk('local')->response($entry->image['path'], null, ['Content-Type' => $entry->image['mime'],
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function canView(Request $request): bool
    {
        return $request->user()->hasModulePermission('replacement', 'view') || $request->user()->hasModulePermission('replacement-items', 'view');
    }

    private function find(Request $request, int $id): Replacement
    {
        abort_unless($this->canView($request), 403);

        return Replacement::query()->visibleTo($request->user())->findOrFail($id);
    }
}
