<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan arus kas di luar penjualan kasir:
 * pengeluaran (bahan baku, upah, dll.) dan pemasukan non-kasir (modal, dll.).
 */
class CashEntry extends Model
{
    use HasFactory;

    public const TYPE_INCOME = 'income';

    public const TYPE_EXPENSE = 'expense';

    public const CATEGORY_CAPITAL = 'Modal / Suntikan Dana';

    public const CATEGORY_OTHER_INCOME = 'Pemasukan Lain-lain';

    /** Daftar kategori tetap untuk setiap jenis catatan. */
    public const CATEGORIES = [
        self::TYPE_INCOME => [
            self::CATEGORY_CAPITAL,
            self::CATEGORY_OTHER_INCOME,
        ],
        self::TYPE_EXPENSE => [
            'Pembelian Bahan Baku',
            'Upah',
            'Biaya Operasional',
            'Pengeluaran Tak Terduga',
        ],
    ];

    protected $fillable = [
        'entry_date',
        'type',
        'category',
        'description',
        'notes',
        'amount',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'amount' => 'decimal:2',
        ];
    }

    /** @return array<string, string> value => label untuk pilihan Jenis di form */
    public static function typeOptions(): array
    {
        return [
            self::TYPE_INCOME => 'Pemasukan',
            self::TYPE_EXPENSE => 'Pengeluaran',
        ];
    }

    /** @return array<string, string> daftar kategori untuk satu jenis (value sama dengan label) */
    public static function categoryOptions(?string $type): array
    {
        $categories = self::CATEGORIES[$type] ?? [];

        return array_combine($categories, $categories);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
