<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use App\Concerns\TeamScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'order_id',
    'order_ref',
    'tracking_number',
    'order_date',
    'return_reported_date',
    'days_to_return',
    'customer_name',
    'product_label',
    'whole_boxes',
    'sachets',
    'total_box',
    'pic_user_id',
    'pic_name',
    'division',
    'closing_type',
    'shipping_cost',
    'return_shipping_cost',
    'profit_loss',
    'return_reason',
    'return_status',
    'notes',
    'created_by_user_id',
    'updated_by_user_id',
])]
class ReturnShipment extends Model
{
    use HasFactory, BelongsToTeam;

    /**
     * 8 tahapan posisi fisik paket return sesuai SOP Tracker Return Aziz Team.
     *
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        'belum_diproses' => 'Belum diproses',
        'proses_dikembalikan' => 'Proses dikembalikan',
        'perjalanan_gudang_jakarta' => 'Dalam perjalanan ke gudang Jakarta',
        'sampai_gudang_jakarta' => 'Sampai gudang Jakarta',
        'dikirim_rumah_raden' => 'Dikirim ke rumah Raden',
        'dikirim_rumah_aziz' => 'Dikirim ke rumah Aziz',
        'dikirim_ulang_customer' => 'Sudah dikirim ulang ke customer',
        'selesai' => 'Selesai',
    ];

    /**
     * Daftar alasan return standar sesuai dropdown Tracker Return.
     *
     * @var array<int, string>
     */
    public const REASONS = [
        'Alamat tidak ditemukan',
        'Customer tolak/batal',
        'Nomor tidak aktif',
        'Barang rusak/cacat',
        'Salah kirim produk',
        'Customer tidak di tempat',
        'COD ditolak',
        'Komplain produk',
        'Lainnya',
    ];

    /**
     * Divisi PIC standar.
     *
     * @var array<int, string>
     */
    public const DIVISIONS = [
        'Advertiser',
        'Customer Service',
        'Junior Dealer',
        'Content Creator',
        'Lainnya',
    ];

    /**
     * Produk utama & paket populer pada Tracker Return.
     *
     * @var array<int, string>
     */
    public const PRODUCT_OPTIONS = [
        'DVN',
        'Sglow',
        'Novia',
        'Erojan',
        'Coffiy',
        'Biolingzhi',
        'BLZ Pro',
        'Erojan + Coffiy',
        '5 sachet coffiy',
    ];

    /**
     * Kanonik komponen produk untuk rekap per produk (bundling dihitung di tiap komponen).
     *
     * @var array<int, string>
     */
    public const RECAP_PRODUCTS = [
        'DVN',
        'Sglow',
        'Novia',
        'Erojan',
        'Coffiy',
        'Biolingzhi',
        'BLZ Pro',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'return_reported_date' => 'date',
            'days_to_return' => 'integer',
            'whole_boxes' => 'decimal:2',
            'sachets' => 'integer',
            'total_box' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'return_shipping_cost' => 'decimal:2',
            'profit_loss' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return static::withoutGlobalScope(TeamScope::class)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->firstOrFail();
    }

    #[Scope]
    protected function forScopedTeam(Builder $query, ?int $teamId): void
    {
        if ($teamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $query->where($this->getTable() . '.team_id', $teamId);
        }
    }

    /**
     * Compute canonical derived metrics: total_box (whole_boxes + sachets/10), profit_loss (ongkir + balik), days_to_return.
     *
     * @return array{total_box: float, profit_loss: float, days_to_return: ?int}
     */
    public static function calculateDerivedMetrics(
        float $wholeBoxes,
        int $sachets,
        float $shippingCost,
        float $returnShippingCost,
        ?string $orderDate,
        string $returnReportedDate
    ): array {
        $totalBox = round(max(0, $wholeBoxes) + (max(0, $sachets) / 10), 2);
        $profitLoss = round(max(0, $shippingCost) + max(0, $returnShippingCost), 2);

        $daysToReturn = null;
        if ($orderDate) {
            $diff = Carbon::parse($orderDate)->startOfDay()->diffInDays(Carbon::parse($returnReportedDate)->startOfDay(), false);
            $daysToReturn = $diff >= 0 ? (int) $diff : 0;
        }

        return [
            'total_box' => $totalBox,
            'profit_loss' => $profitLoss,
            'days_to_return' => $daysToReturn,
        ];
    }

    /**
     * Map Excel/display status string to canonical status key.
     */
    public static function normalizeStatusKey(?string $raw): string
    {
        $clean = mb_strtolower(trim((string) $raw));
        if ($clean === '') {
            return 'belum_diproses';
        }

        if (isset(self::STATUS_LABELS[$clean])) {
            return $clean;
        }

        foreach (self::STATUS_LABELS as $key => $label) {
            if (mb_strtolower($label) === $clean) {
                return $key;
            }
        }

        return match (true) {
            str_contains($clean, 'selesai') => 'selesai',
            str_contains($clean, 'kirim ulang') => 'dikirim_ulang_customer',
            str_contains($clean, 'aziz') => 'dikirim_rumah_aziz',
            str_contains($clean, 'raden') => 'dikirim_rumah_raden',
            str_contains($clean, 'sampai gudang') => 'sampai_gudang_jakarta',
            str_contains($clean, 'perjalanan') => 'perjalanan_gudang_jakarta',
            str_contains($clean, 'proses dikembalikan') || str_contains($clean, 'dikembalikan') => 'proses_dikembalikan',
            default => 'belum_diproses',
        };
    }

    /**
     * Match product label to canonical recap product keys (bundles count in each component).
     *
     * @return array<int, string>
     */
    public static function matchedRecapProducts(string $productLabel): array
    {
        $lower = mb_strtolower(trim($productLabel));
        if ($lower === '') {
            return [];
        }

        $matched = [];
        if (str_contains($lower, 'dvn')) {
            $matched[] = 'DVN';
        }
        if (str_contains($lower, 'sglow') || str_contains($lower, 's-glow')) {
            $matched[] = 'Sglow';
        }
        if (str_contains($lower, 'novia')) {
            $matched[] = 'Novia';
        }
        if (str_contains($lower, 'erojan')) {
            $matched[] = 'Erojan';
        }
        if (str_contains($lower, 'coffiy')) {
            $matched[] = 'Coffiy';
        }
        if (str_contains($lower, 'blz pro')) {
            $matched[] = 'BLZ Pro';
        } elseif (str_contains($lower, 'biolingzhi') || str_contains($lower, 'blz')) {
            $matched[] = 'Biolingzhi';
        }

        return $matched;
    }
}
