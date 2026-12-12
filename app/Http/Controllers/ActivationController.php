<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\ReviewActivation;
use App\Actions\Inventory\SaveActivation;
use App\BiharLocations;
use App\DataTable;
use App\Http\Requests\SaveActivationRequest;
use App\Models\Activation;
use App\Models\Activity;
use App\Models\Party;
use App\Models\Role;
use App\Models\StockUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivationController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Activation::class);

        return $this->register($request);
    }

    public function report(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('activation-report', 'view'), 403);

        return $this->register($request, true);
    }

    private function register(Request $request, bool $report = false): View
    {
        $filters = DataTable::filters($request, ['number', 'customer_name', 'activation_date', 'expires_on', 'created_at'], 'created_at', 'desc');
        $query = $this->filtered($request, $filters['search']);

        return view('activations.index', [
            'title' => $report ? 'Activation report' : 'Activations', 'report' => $report, 'filters' => $filters,
            'activations' => (clone $query)->with(['party.user.role', 'creator', 'reviewer'])->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString(),
            'metrics' => ['total' => (clone $query)->count(), 'pending' => (clone $query)->where('status', 'pending')->count(),
                'approved' => (clone $query)->where('status', 'active')->count(), 'expired' => (clone $query)->where('status', 'active')->whereDate('expires_on', '<', today())->count()],
            'roles' => $request->user()->isAdministrator() ? Role::query()->orderBy('name')->get() : collect(),
            'parties' => $request->user()->isAdministrator() ? Party::query()->whereHas('record')->whereHas('user')->orderBy('name')->get() : collect(),
        ]);
    }

    /** @return Builder<Activation> */
    private function filtered(Request $request, string $search): Builder
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'active', 'rejected', 'replaced', 'expired', 'upcoming', 'expiring'])],
            'role_id' => ['nullable', 'integer'], 'party_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $query = Activation::query()->visibleTo($request->user());
        if ($search !== '') {
            $query->where(fn ($query) => $query->where('number', 'like', '%'.$search.'%')
                ->orWhere('customer_name', 'like', '%'.$search.'%')->orWhere('customer_phone', 'like', '%'.$search.'%')
                ->orWhere('vehicle_registration', 'like', '%'.$search.'%')
                ->orWhereHas('stockUnit', fn ($units) => $units->where('serial_number', 'like', '%'.$search.'%')->orWhere('rto_serial_number', 'like', '%'.$search.'%'))
                ->orWhereHas('party', fn ($parties) => $parties->where('name', 'like', '%'.$search.'%')));
        }
        foreach (['role_id', 'party_id'] as $key) {
            $query->when($data[$key] ?? null, fn ($query, $value) => $query->where($key, $value));
        }
        $query->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('activation_date', '>=', $date))
            ->when($data['to'] ?? null, fn ($query, $date) => $query->whereDate('activation_date', '<=', $date));
        $status = $data['status'] ?? null;
        if (in_array($status, ['pending', 'active', 'rejected', 'replaced'], true)) {
            $query->where('status', $status);
        } elseif ($status === 'expired') {
            $query->where('status', 'active')->whereDate('expires_on', '<', today());
        } elseif ($status === 'upcoming') {
            $query->where('status', 'active')->whereDate('activation_date', '>', today());
        } elseif ($status === 'expiring') {
            $query->where('status', 'active')->whereDate('activation_date', '<=', today())->whereBetween('expires_on', [today(), today()->addDays(30)]);
        }

        return $query;
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Activation::class);

        return $this->form($request);
    }

    private function form(Request $request, ?Activation $activation = null): View
    {
        $party = $activation ? $activation->party : Party::query()->where('user_id', $request->user()->id)->first();
        $district = old('district', $activation?->district);

        return view('activations.form', ['title' => $activation ? 'Edit '.$activation->number : 'New activation',
            'activation' => $activation, 'selfParty' => $party,
            'roles' => $request->user()->isAdministrator() ? Role::query()->orderBy('name')->get() : collect(),
            'districts' => BiharLocations::districts(),
            'cities' => BiharLocations::cities(is_string($district) ? $district : null),
            'token' => old('submission_token', (string) Str::uuid())]);
    }

    public function store(SaveActivationRequest $request, SaveActivation $save): RedirectResponse
    {
        $activation = $save->execute($request->user(), $request->validated());

        return redirect()->route('activations.show', $activation->id)->with('success', $activation->status === 'active'
            ? 'Device activated. The serial is out of party stock and its certificate is ready.'
            : 'Activation request submitted. The serial is reserved until an administrator reviews it.');
    }

    public function show(Request $request, int $activation): View
    {
        $entry = $this->find($request, $activation)->load(['party.user.role', 'stockUnit.item', 'creator', 'reviewer']);

        return view('activations.show', ['title' => $entry->number, 'activation' => $entry,
            'history' => Activity::query()->where('subject_type', $entry->getMorphClass())->where('subject_id', $entry->id)->latest('id')->limit(20)->get()]);
    }

    public function edit(Request $request, int $activation): View
    {
        $entry = $this->find($request, $activation);
        Gate::authorize('update', $entry);

        return $this->form($request, $entry);
    }

    public function update(SaveActivationRequest $request, int $activation, SaveActivation $save): RedirectResponse
    {
        $entry = $this->find($request, $activation);
        Gate::authorize('update', $entry);
        $save->execute($request->user(), $request->validated(), $entry);

        return redirect()->route('activations.show', $entry->id)->with('success', 'Activation updated. Validity was recalculated as the fitting date plus 365 days.');
    }

    public function review(Request $request, int $activation, string $decision, ReviewActivation $review): RedirectResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);
        $entry = $this->find($request, $activation);
        Gate::authorize('review', $entry);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1'],
            'reason' => [$decision === 'reject' ? 'required' : 'nullable', 'string', 'max:1000']]);
        $review->execute($request->user(), $entry, $decision, (int) $data['revision'], $data['reason'] ?? null);

        return back()->with('success', $decision === 'approve' ? 'Activation approved. Stock and certificate are updated.' : 'Request returned. Its stock reservation has been released.');
    }

    public function parties(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdministrator(), 403);
        $data = $request->validate(['role_id' => ['required', 'integer', Rule::exists('roles', 'id')]]);

        return response()->json(Party::query()->whereHas('record')->whereHas('user', fn ($users) => $users->where('role_id', $data['role_id']))
            ->orderBy('name')->get(['business_record_id', 'name'])->map(fn ($party) => ['id' => $party->business_record_id, 'name' => $party->name]));
    }

    public function serials(Request $request): JsonResponse
    {
        Gate::authorize('create', Activation::class);
        $admin = $request->user()->isAdministrator();
        $data = $request->validate(['party_id' => [$admin ? 'required' : 'nullable', 'integer'], 'role_id' => [$admin ? 'required' : 'nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'], 'verify_id' => ['nullable', 'integer']]);
        $party = Party::query()->whereHas('record')
            ->when($admin, fn ($query) => $query->where('business_record_id', $data['party_id'])->whereHas('user', fn ($users) => $users->where('role_id', $data['role_id'])),
                fn ($query) => $query->where('user_id', $request->user()->id))->firstOrFail();
        abort_unless($admin || empty($data['party_id']) || (int) $data['party_id'] === $party->business_record_id, 403);
        $query = StockUnit::query()->available()->where('holder_party_id', $party->business_record_id)->with('item.itemProfile');
        if (! empty($data['verify_id'])) {
            return response()->json($this->serialOption($query->whereKey($data['verify_id'])->firstOrFail()));
        }
        $query->when($data['search'] ?? null, fn ($query, $term) => $query->where(fn ($query) => $query->where('serial_number', 'like', '%'.$term.'%')
            ->orWhere('rto_serial_number', 'like', '%'.$term.'%')->orWhereHas('item', fn ($items) => $items->where('name', 'like', '%'.$term.'%'))));

        return response()->json(['count' => (clone $query)->count(), 'serials' => $query->orderBy('serial_number')->limit(500)->get()->map(fn ($unit) => $this->serialOption($unit))]);
    }

    /** @return array<string, mixed> */
    private function serialOption(StockUnit $unit): array
    {
        return ['id' => $unit->id, 'item_name' => $unit->item->name, 'code' => $unit->item->itemProfile?->code,
            'type' => $unit->item_type->label(), 'serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number];
    }

    public function cities(Request $request): JsonResponse
    {
        Gate::authorize('create', Activation::class);
        $data = $request->validate(['district' => ['required', Rule::in(BiharLocations::districts())]]);

        return response()->json(BiharLocations::cities($data['district']));
    }

    public function document(Request $request, int $activation, string $document): StreamedResponse
    {
        $entry = $this->find($request, $activation);
        $file = $entry->documents[$document] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    public function certificate(Request $request, int $activation): View
    {
        $entry = $this->find($request, $activation)->load('reviewer');
        abort_unless($entry->status === 'active', 403);

        return view('activations.certificate', ['title' => 'Certificate '.$entry->number, 'activation' => $entry]);
    }

    public function logo(Request $request, int $activation): StreamedResponse
    {
        $entry = $this->find($request, $activation);
        $path = $entry->company_snapshot['logo_path'] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->hasModulePermission('activation-report', 'view'), 403);
        $filters = DataTable::filters($request, ['number', 'customer_name', 'activation_date', 'expires_on', 'created_at'], 'created_at', 'desc');
        $query = $this->filtered($request, $filters['search']);

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                return;
            }
            fputcsv($stream, ['Certificate', 'Party', 'Device', 'Device serial', 'RTO serial', 'Customer', 'Phone', 'Vehicle', 'District', 'City', 'Fitting date', 'Expires on', 'Status'], escape: '');
            foreach ($query->orderBy('id')->lazyById(200) as $entry) {
                $row = [$entry->number, $entry->dealer_snapshot['name'] ?? '', $entry->device_snapshot['name'] ?? '',
                    $entry->device_snapshot['serial_number'] ?? '', $entry->device_snapshot['rto_serial_number'] ?? '',
                    $entry->customer_name, $entry->customer_phone, $entry->vehicle_registration, $entry->district, $entry->city,
                    $entry->activation_date->toDateString(), $entry->expires_on->toDateString(), $entry->validity()];
                fputcsv($stream, array_map(fn ($value) => preg_match('/^[\\s]*[=+@-]/', (string) $value) ? "'".$value : $value, $row), escape: '');
            }
            fclose($stream);
        }, 'activation-report-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function find(Request $request, int $id): Activation
    {
        $activation = Activation::query()->visibleTo($request->user())->findOrFail($id);
        Gate::authorize('view', $activation);

        return $activation;
    }
}
