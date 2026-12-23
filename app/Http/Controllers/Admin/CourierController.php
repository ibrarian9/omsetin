<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CourierController extends Controller
{
    public function __construct(
        protected ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): Response
    {
        $this->ensureOwner($request);

        $couriers = Courier::query()
            ->withCount(['orders as orders_count' => fn ($q) => $q->withTrashed()])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(fn (Courier $courier) => [
                'id' => $courier->id,
                'code' => $courier->code,
                'name' => $courier->name,
                'tracking_url_template' => $courier->tracking_url_template,
                'default_return_shipping_multiplier' => (float) $courier->default_return_shipping_multiplier,
                'is_active' => (bool) $courier->is_active,
                'orders_count' => (int) ($courier->orders_count ?? 0),
                'created_at' => $courier->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $total = count($couriers);
        $active = count(array_filter($couriers, fn ($c) => $c['is_active']));

        return Inertia::render('Admin/Couriers', [
            'couriers' => $couriers,
            'summary' => [
                'total' => $total,
                'active' => $active,
                'inactive' => $total - $active,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        $data = $this->validateCourierPayload($request);

        $courier = Courier::create($data);
        app(\App\Services\ReferenceDataCache::class)->forgetCouriers();

        $this->activityLogger->log(
            'master_data',
            'courier_created',
            "{$actor->name} menambahkan jasa pengiriman {$courier->name} ({$courier->code})",
            [
                'user' => $actor,
                'subject' => $courier,
                'subject_label' => "{$courier->name} ({$courier->code})",
                'after' => $courier->only(['code', 'name', 'tracking_url_template', 'default_return_shipping_multiplier', 'is_active']),
                'request' => $request,
            ]
        );

        return back()->with('success', "Jasa pengiriman {$courier->name} berhasil ditambahkan dan siap dipilih di dropdown order.");
    }

    public function update(Request $request, Courier $courier): RedirectResponse
    {
        $actor = $this->ensureOwner($request);
        $data = $this->validateCourierPayload($request, $courier);

        if ($courier->is_active && ! $data['is_active'] && Courier::where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages([
                'is_active' => 'Minimal harus ada 1 jasa pengiriman yang aktif di sistem.',
            ]);
        }

        $before = $courier->only(['code', 'name', 'tracking_url_template', 'default_return_shipping_multiplier', 'is_active']);
        $courier->update($data);
        app(\App\Services\ReferenceDataCache::class)->forgetCouriers();

        $this->activityLogger->log(
            'master_data',
            'courier_updated',
            "{$actor->name} memperbarui jasa pengiriman {$courier->name} ({$courier->code})",
            [
                'user' => $actor,
                'subject' => $courier,
                'subject_label' => "{$courier->name} ({$courier->code})",
                'before' => $before,
                'after' => $courier->only(['code', 'name', 'tracking_url_template', 'default_return_shipping_multiplier', 'is_active']),
                'request' => $request,
            ]
        );

        return back()->with('success', "Jasa pengiriman {$courier->name} berhasil diperbarui.");
    }

    public function toggle(Request $request, Courier $courier): RedirectResponse
    {
        $actor = $this->ensureOwner($request);

        if ($courier->is_active && Courier::where('is_active', true)->count() <= 1) {
            return back()->withErrors([
                'courier' => 'Minimal harus ada 1 jasa pengiriman yang aktif di sistem.',
            ]);
        }

        $before = ['is_active' => (bool) $courier->is_active];
        $courier->update(['is_active' => ! $courier->is_active]);
        app(\App\Services\ReferenceDataCache::class)->forgetCouriers();

        $statusText = $courier->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $this->activityLogger->log(
            'master_data',
            'courier_toggled',
            "{$actor->name} mengubah status jasa pengiriman {$courier->name} menjadi {$statusText}",
            [
                'user' => $actor,
                'subject' => $courier,
                'subject_label' => "{$courier->name} ({$courier->code})",
                'before' => $before,
                'after' => ['is_active' => (bool) $courier->is_active],
                'request' => $request,
            ]
        );

        return back()->with('success', "Jasa pengiriman {$courier->name} berhasil {$statusText}.");
    }

    public function destroy(Request $request, Courier $courier): RedirectResponse
    {
        $actor = $this->ensureOwner($request);

        if ($courier->orders()->withTrashed()->exists()) {
            return back()->withErrors([
                'courier' => "Jasa pengiriman {$courier->name} sudah digunakan pada data order historis. Nonaktifkan saja agar data lama tetap aman.",
            ]);
        }

        if ($courier->is_active && Courier::where('is_active', true)->count() <= 1) {
            return back()->withErrors([
                'courier' => 'Minimal harus ada 1 jasa pengiriman yang aktif di sistem.',
            ]);
        }

        $before = $courier->only(['code', 'name', 'tracking_url_template', 'default_return_shipping_multiplier', 'is_active']);
        $label = "{$courier->name} ({$courier->code})";
        $courier->delete();
        app(\App\Services\ReferenceDataCache::class)->forgetCouriers();

        $this->activityLogger->log(
            'master_data',
            'courier_deleted',
            "{$actor->name} menghapus jasa pengiriman {$label}",
            [
                'user' => $actor,
                'subject_label' => $label,
                'before' => $before,
                'after' => null,
                'request' => $request,
            ]
        );

        return back()->with('success', "Jasa pengiriman {$label} berhasil dihapus.");
    }

    protected function ensureOwner(Request $request): \App\Models\User
    {
        $actor = $request->user();
        if (! $actor || ! $actor->isOwner()) {
            abort(403, 'Hanya Super Admin (Owner) yang dapat mengelola master jasa pengiriman.');
        }

        return $actor;
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateCourierPayload(Request $request, ?Courier $ignore = null): array
    {
        $normalizedCode = strtolower(trim((string) $request->input('code', '')));
        $normalizedCode = preg_replace('/\s+/', '-', $normalizedCode) ?? $normalizedCode;
        $request->merge(['code' => $normalizedCode]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'code' => [
                'required',
                'string',
                'min:2',
                'max:30',
                'regex:/^[a-z0-9][a-z0-9_-]*$/',
                Rule::unique('couriers', 'code')->ignore($ignore?->id),
            ],
            'default_return_shipping_multiplier' => ['required', 'numeric', 'min:0', 'max:10'],
            'tracking_url_template' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $trimmed = trim((string) $value);
                    if ($trimmed === '') {
                        return;
                    }
                    $candidate = str_replace('{tracking_number}', 'TEST123456', $trimmed);
                    if (! filter_var($candidate, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $candidate)) {
                        $fail('Template URL tracking harus berupa tautan http:// atau https:// yang valid.');
                    }
                },
            ],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'code.regex' => 'Kode ekspedisi hanya boleh huruf kecil, angka, tanda hubung (-), atau garis bawah (_).',
            'code.unique' => 'Kode ekspedisi tersebut sudah terdaftar.',
        ]);

        $trackingTemplate = trim((string) ($validated['tracking_url_template'] ?? ''));

        return [
            'name' => trim((string) $validated['name']),
            'code' => (string) $validated['code'],
            'default_return_shipping_multiplier' => round((float) $validated['default_return_shipping_multiplier'], 2),
            'tracking_url_template' => $trackingTemplate !== '' ? $trackingTemplate : null,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ];
    }
}

