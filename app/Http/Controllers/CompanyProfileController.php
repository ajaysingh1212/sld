<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Invoice;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('invoices.company', ['title' => 'Company & invoice settings', 'profile' => $request->user()->company_profile ?? []]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['gst' => strtoupper(trim((string) $request->input('gst', ''))), 'pan' => strtoupper(trim((string) $request->input('pan', '')))]);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'email' => ['nullable', 'email', 'max:150'], 'phone' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:500'], 'gst' => ['nullable', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'], 'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'], 'terms' => ['nullable', 'string', 'max:5000'], 'bank' => ['nullable', 'string', 'max:1000'], 'theme' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $before = $request->user()->company_profile ?? [];
        $data['logo_path'] = $before['logo_path'] ?? null;
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('company-logos', 'local');
        }
        unset($data['logo']);
        $request->user()->forceFill(['company_profile' => $data])->save();
        Activity::record($request->user(), 'Updated company invoice settings', $request->user(), $before, $data);

        return back()->with('success', 'Company invoice settings saved. New documents use these details.');
    }

    public function documentLogo(Request $request, string $type, int $record): StreamedResponse
    {
        $document = $type === 'invoice' ? Invoice::query()->visibleTo($request->user())->findOrFail($record) : PurchaseDocument::query()->visibleTo($request->user())->findOrFail($record);
        $path = $document->company_snapshot['logo_path'] ?? null;
        abort_unless(! empty($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function logo(Request $request, int $user): StreamedResponse
    {
        $owner = User::query()->findOrFail($user);
        $path = $owner->company_profile['logo_path'] ?? null;
        abort_unless(! empty($path), 404);
        $visible = $request->user()->id === $owner->id || $request->user()->isAdministrator() || Invoice::query()->visibleTo($request->user())->where('created_by', $owner->id)->exists() || PurchaseDocument::query()->visibleTo($request->user())->where('created_by', $owner->id)->exists();
        abort_unless($visible, 403);

        return Storage::disk('local')->response($path);
    }
}
