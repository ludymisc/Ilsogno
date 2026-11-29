<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\Stock;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Filament\Schemas\Components\View;
use Illuminate\Support\Facades\DB;

class Dashboard extends Page
{
    /** Samakan dengan LOW_STOCK_THRESHOLD di StockManagement. */
    protected const LOW_STOCK_THRESHOLD = 5;

    /** Jumlah maksimal kartu per tab "Perlu Perhatian". */
    protected const LIST_LIMIT = 6;

    protected static ?string $slug = 'dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = -100;

    public function getTitle(): string | Htmlable
    {
        return 'Dashboard';
    }

    public function getSubheading(): string | Htmlable | null
    {
        $now = now('Asia/Jakarta');
        $hour = (int) $now->format('H');

        $greeting = match (true) {
            $hour < 11 => 'Selamat pagi',
            $hour < 15 => 'Selamat siang',
            $hour < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };

        $name = auth()->user()?->name ?? '';

        return trim("{$greeting}, {$name}") . '. Data diperbarui otomatis setiap 60 detik · terakhir '
            . $now->format('H:i') . ' WIB.';
    }

    /* ------------------------------------------------------------------
     | Header actions: aksi cepat langsung dari dashboard
     * ------------------------------------------------------------------ */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Segarkan')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    Notification::make()->title('Data diperbarui')->success()->send();
                }),

            Action::make('quickRestock')
                ->label('Tambah Stok')
                ->icon('heroicon-o-plus-circle')
                ->color('success')
                ->visible(fn (): bool => StockManagement::canAccess())
                ->modalIcon('heroicon-o-plus-circle')
                ->modalWidth(Width::Medium)
                ->modalHeading('Tambah Stok Cepat')
                ->modalDescription('Pilih bahan lalu masukkan jumlah yang ditambahkan.')
                ->modalSubmitActionLabel('Tambah')
                ->schema([
                    Select::make('stock_id')
                        ->label('Bahan')
                        ->prefixIcon('heroicon-o-archive-box')
                        ->options(fn (): array => Stock::query()
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (Stock $s): array => [
                                $s->id => "{$s->name} (sisa " . number_format((float) $s->quantity, 3, '.', '') . " {$s->unit})",
                            ])
                            ->all())
                        ->searchable()
                        ->required(),

                    TextInput::make('addDelta')
                        ->label('Jumlah Tambahan')
                        ->prefixIcon('heroicon-o-plus')
                        ->numeric()
                        ->step('0.001')
                        ->minValue(0.001)
                        ->maxValue(999999999.999)
                        ->required()
                        ->placeholder('2.500'),
                ])
                ->action(function (array $data): void {
                    $stock = Stock::query()->findOrFail($data['stock_id']);

                    $this->addStock($stock, $data['addDelta']);
                }),

            Action::make('quickProduct')
                ->label('Tambah Produk')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->visible(fn (): bool => ProductManagement::canAccess())
                ->modalIcon('heroicon-o-cube')
                ->modalWidth(Width::Medium)
                ->modalHeading('Tambah Produk Cepat')
                ->modalDescription('Resep bisa diatur setelah produk disimpan.')
                ->modalSubmitActionLabel('Simpan')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Produk')
                        ->prefixIcon('heroicon-o-cube')
                        ->required()
                        ->maxLength(255),

                    TextInput::make('price')
                        ->label('Harga')
                        ->prefix('Rp')
                        ->numeric()
                        ->step('0.01')
                        ->minValue(0)
                        ->maxValue(9999999999.99)
                        ->required(),

                    Toggle::make('is_active')
                        ->label('Produk Aktif')
                        ->onColor('success')
                        ->default(true),
                ])
                ->action(function (array $data): void {
                    Product::create([
                        'name' => trim((string) $data['name']),
                        'sku' => null,
                        'price' => number_format((float) $data['price'], 2, '.', ''),
                        'description' => null,
                        'is_active' => (bool) ($data['is_active'] ?? true),
                    ]);

                    Notification::make()
                        ->title('Produk berhasil ditambahkan')
                        ->body('Jangan lupa atur resepnya.')
                        ->success()
                        ->send();
                }),
        ];
    }

    protected function addStock(Stock $stock, $delta): void
    {
        $stock->refresh();

        $current = number_format((float) $stock->quantity, 3, '.', '');
        $delta = number_format((float) $delta, 3, '.', '');

        $stock->update(['quantity' => bcadd($current, $delta, 3)]);

        Notification::make()
            ->title("Stok {$stock->name} bertambah +{$delta} {$stock->unit}")
            ->success()
            ->send();
    }

    /* ------------------------------------------------------------------
     | Konten halaman
     * ------------------------------------------------------------------ */
    public function content(Schema $schema): Schema
    {
        $totalProducts = Product::query()->count();
        $activeProducts = Product::query()->where('is_active', true)->count();

        $noRecipeQuery = Product::query()->doesntHave('recipes');
        $noRecipe = (clone $noRecipeQuery)->count();
        $noRecipeList = (clone $noRecipeQuery)->orderBy('name')->limit(self::LIST_LIMIT)->get();

        $lowQuery = Stock::query()
            ->where('quantity', '>', 0)
            ->where('quantity', '<=', self::LOW_STOCK_THRESHOLD);
        $lowStock = (clone $lowQuery)->count();
        $lowList = (clone $lowQuery)->orderBy('quantity')->limit(self::LIST_LIMIT)->get();

        $outQuery = Stock::query()->where('quantity', '<=', 0);
        $outOfStock = (clone $outQuery)->count();
        $outList = (clone $outQuery)->orderBy('name')->limit(self::LIST_LIMIT)->get();

        return $schema->components([
            View::make('filament.dashboard.overview')
                ->viewData($this->salesSnapshot()),
        
        // Kartu statistik: bisa diklik, menuju halaman terkait dengan filter aktif.
            Grid::make([
                'default' => 1,
                'sm' => 2,
                'xl' => 4,
            ])
                ->extraAttributes(['wire:poll.60s' => ''])
                ->schema([
                    $this->statCard(
                        title: 'Produk Aktif',
                        value: $activeProducts,
                        note: "dari {$totalProducts} total produk",
                        icon: 'heroicon-o-building-storefront',
                        color: 'primary',
                        url: $this->link(ProductManagement::class, [
                            'tableFilters' => ['is_active' => ['value' => '1']],
                        ]),
                    ),
                    $this->statCard(
                        title: 'Produk Tanpa Resep',
                        value: $noRecipe,
                        note: $noRecipe > 0 ? 'Klik untuk melengkapi resep' : 'Semua produk sudah punya resep',
                        icon: $noRecipe > 0 ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle',
                        color: $noRecipe > 0 ? 'warning' : 'success',
                        url: $this->link(ProductManagement::class, [
                            'tableFilters' => ['has_recipe' => ['value' => '0']],
                        ]),
                    ),
                    $this->statCard(
                        title: 'Stok Menipis',
                        value: $lowStock,
                        note: $lowStock > 0 ? 'Klik untuk melihat & restock' : 'Tidak ada stok menipis',
                        icon: $lowStock > 0 ? 'heroicon-o-arrow-trending-down' : 'heroicon-o-check-circle',
                        color: $lowStock > 0 ? 'warning' : 'success',
                        url: $this->link(StockManagement::class, [
                            'tableFilters' => ['status' => ['value' => 'low']],
                        ]),
                    ),
                    $this->statCard(
                        title: 'Stok Habis',
                        value: $outOfStock,
                        note: $outOfStock > 0 ? 'Klik untuk melihat bahan habis' : 'Semua bahan tersedia',
                        icon: $outOfStock > 0 ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle',
                        color: $outOfStock > 0 ? 'danger' : 'success',
                        url: $this->link(StockManagement::class, [
                            'tableFilters' => ['status' => ['value' => 'out']],
                        ]),
                    ),
                ]),

            // Tab "Perlu Perhatian": tindak lanjut langsung dari dashboard.
            Section::make('Perlu Perhatian')
                ->description('Pilih tab, lalu tindak lanjuti langsung dari sini.')
                ->icon('heroicon-o-bell-alert')
                ->iconColor('warning')
                ->schema([
                    Tabs::make('attention')
                        ->tabs([
                            Tab::make('Stok Menipis')
                                ->icon('heroicon-o-arrow-trending-down')
                                ->badge($lowStock)
                                ->badgeColor($lowStock > 0 ? 'warning' : 'success')
                                ->schema($this->tabContent(
                                    cards: $this->stockCards($lowList, 'warning'),
                                    total: $lowStock,
                                    viewAllUrl: $this->link(StockManagement::class, [
                                        'tableFilters' => ['status' => ['value' => 'low']],
                                    ]),
                                    emptyMessage: 'Tidak ada stok yang menipis.',
                                )),

                            Tab::make('Stok Habis')
                                ->icon('heroicon-o-x-circle')
                                ->badge($outOfStock)
                                ->badgeColor($outOfStock > 0 ? 'danger' : 'success')
                                ->schema($this->tabContent(
                                    cards: $this->stockCards($outList, 'danger'),
                                    total: $outOfStock,
                                    viewAllUrl: $this->link(StockManagement::class, [
                                        'tableFilters' => ['status' => ['value' => 'out']],
                                    ]),
                                    emptyMessage: 'Semua bahan tersedia.',
                                )),

                            Tab::make('Tanpa Resep')
                                ->icon('heroicon-o-beaker')
                                ->badge($noRecipe)
                                ->badgeColor($noRecipe > 0 ? 'warning' : 'success')
                                ->schema($this->tabContent(
                                    cards: $this->productCards($noRecipeList),
                                    total: $noRecipe,
                                    viewAllUrl: $this->link(ProductManagement::class, [
                                        'tableFilters' => ['has_recipe' => ['value' => '0']],
                                    ]),
                                    emptyMessage: 'Semua produk sudah punya resep.',
                                )),
                        ]),
                ]),

            Section::make('Akses Cepat')
                ->description('Pintasan ke halaman yang sering Anda gunakan.')
                ->icon('heroicon-o-bolt')
                ->iconColor('primary')
                ->collapsible()
                ->schema([
                    Grid::make([
                        'default' => 1,
                        'md' => 3,
                    ])->schema($this->quickLinkCards()),
                ]),
        ]);
    }

        /**
     * Data kartu penjualan hari ini (WIB). Omzet hanya dari transaksi "completed".
     */
    protected function salesSnapshot(): array
    {
        $appTz = config('app.timezone');
        $today = now('Asia/Jakarta')->startOfDay();

        $start = $today->copy()->setTimezone($appTz);
        $end = $today->copy()->endOfDay()->setTimezone($appTz);
        $prevStart = $today->copy()->subDay()->setTimezone($appTz);
        $prevEnd = $today->copy()->subDay()->endOfDay()->setTimezone($appTz);

        $completed = fn ($from, $to) => Transaction::query()
            ->where('status', 'completed')
            ->whereBetween('created_at', [$from, $to]);

        $total = (float) $completed($start, $end)->sum('total_amount');
        $count = $completed($start, $end)->count();
        $prevTotal = (float) $completed($prevStart, $prevEnd)->sum('total_amount');
        $delta = $prevTotal > 0 ? (int) round((($total - $prevTotal) / $prevTotal) * 100) : null;

        $rows = TransactionItem::query()
            ->join('transaction', 'transaction.id', '=', 'transaction_items.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_items.product_id')
            ->where('transaction.status', 'completed')
            ->whereBetween('transaction.created_at', [$start, $end])
            ->groupBy('products.id', 'products.name')
            ->orderByRaw('SUM(transaction_items.quantity) DESC')
            ->limit(5)
            ->selectRaw('products.name as name, SUM(transaction_items.quantity) as qty')
            ->get();

        $max = (float) ($rows->max('qty') ?: 1);

        $top = $rows->map(fn ($r): array => [
            'name' => $r->name,
            'qty' => (int) round((float) $r->qty),
            'pct' => max(6, (int) round(((float) $r->qty / $max) * 100)),
        ])->all();

        $recent = $completed($start, $end)
            ->with('items.product')
            ->latest()
            ->limit(4)
            ->get()
            ->map(function (Transaction $t): array {
                $names = $t->items->map(fn ($i) => $i->product?->name)->filter()->values();
                $title = $names->take(2)->implode(', ');

                if ($names->count() > 2) {
                    $title .= ' +' . ($names->count() - 2);
                }

                return [
                    'title' => $title !== '' ? $title : $t->transaction_code,
                    'time' => $t->created_at->copy()->setTimezone('Asia/Jakarta')->format('H.i'),
                    'method' => match (strtolower((string) $t->payment_method)) {
                        'qris' => 'QRIS',
                        'cash' => 'Tunai',
                        default => ucfirst((string) $t->payment_method) ?: '-',
                    },
                    'amount' => 'Rp ' . number_format((float) $t->total_amount, 0, ',', '.'),
                ];
            })
            ->all();

        return [
            'total' => number_format($total, 0, ',', '.'),
            'count' => $count,
            'delta' => $delta,
            'top' => $top,
            'recent' => $recent,
            'inputUrl' => $this->link(InputOrder::class),
            'reportUrl' => $this->link(SalesDashboard::class),
        ];
    }

    /* ------------------------------------------------------------------
     | Helper komponen
     * ------------------------------------------------------------------ */

    /** URL ke halaman lain, atau null kalau user tidak punya akses. */
    protected function link(string $page, array $params = []): ?string
    {
        return $page::canAccess() ? $page::getUrl($params) : null;
    }

    protected function statCard(string $title, int $value, string $note, string $icon, string $color, ?string $url = null): Section
    {
        $section = Section::make($title)
            ->icon($icon)
            ->iconColor($color)
            ->compact()
            ->schema([
                Text::make((string) $value)
                    ->size(TextSize::Large)
                    ->weight(FontWeight::Bold)
                    ->color($color),

                Text::make($note)
                    ->size(TextSize::Small)
                    ->color('gray'),
            ]);

        if ($url) {
            $safeUrl = e($url);

            $section->extraAttributes([
                'style' => 'cursor:pointer; transition:transform .15s ease, box-shadow .15s ease;',
                'onclick' => "window.location.href='{$safeUrl}'",
                'onmouseover' => "this.style.transform='translateY(-3px)'; this.style.boxShadow='0 8px 20px rgba(0,0,0,.10)'",
                'onmouseout' => "this.style.transform='none'; this.style.boxShadow='none'",
            ]);
        }

        return $section;
    }

    /**
     * @param  array<int, Section>  $cards
     * @return array<int, mixed>
     */
    protected function tabContent(array $cards, int $total, ?string $viewAllUrl, string $emptyMessage): array
    {
        if ($cards === []) {
            return [
                Text::make($emptyMessage)
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->weight(FontWeight::SemiBold),
            ];
        }

        $content = [
            Grid::make([
                'default' => 1,
                'md' => 2,
                'xl' => 3,
            ])->schema($cards),
        ];

        if ($total > count($cards) && $viewAllUrl) {
            $remaining = $total - count($cards);

            $content[] = Actions::make([
                Action::make('viewAll' . md5($viewAllUrl))
                    ->label("Lihat {$remaining} lainnya")
                    ->icon('heroicon-m-arrow-right')
                    ->iconPosition(IconPosition::After)
                    ->color('gray')
                    ->link()
                    ->url($viewAllUrl),
            ]);
        }

        return $content;
    }

    /**
     * @param  Collection<int, Stock>  $stocks
     * @return array<int, Section>
     */
    protected function stockCards(Collection $stocks, string $color): array
    {
        return $stocks
            ->map(function (Stock $stock) use ($color): Section {
                $qty = number_format((float) $stock->quantity, 3, '.', '');

                $card = Section::make($stock->name)
                    ->description("Sisa {$qty} {$stock->unit}")
                    ->icon('heroicon-o-archive-box')
                    ->iconColor($color)
                    ->compact();

                if (! StockManagement::canAccess()) {
                    return $card->schema([]);
                }

                return $card->schema([
                    Actions::make([
                        Action::make("restock_{$stock->id}")
                            ->label('Tambah Stok')
                            ->icon('heroicon-o-plus-circle')
                            ->color('success')
                            ->button()
                            ->outlined()
                            ->size('sm')
                            ->modalWidth(Width::Medium)
                            ->modalIcon('heroicon-o-plus-circle')
                            ->modalHeading("Tambah Stok: {$stock->name}")
                            ->modalDescription("Stok saat ini: {$qty} {$stock->unit}")
                            ->modalSubmitActionLabel('Tambah')
                            ->schema([
                                TextInput::make('addDelta')
                                    ->label('Jumlah Tambahan')
                                    ->prefixIcon('heroicon-o-plus')
                                    ->numeric()
                                    ->step('0.001')
                                    ->minValue(0.001)
                                    ->maxValue(999999999.999)
                                    ->required()
                                    ->autofocus()
                                    ->suffix($stock->unit)
                                    ->placeholder('2.500'),
                            ])
                            ->action(fn (array $data) => $this->addStock($stock, $data['addDelta'])),
                    ]),
                ]);
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<int, Section>
     */
    protected function productCards(Collection $products): array
    {
        return $products
            ->map(function (Product $product): Section {
                $card = Section::make($product->name)
                    ->description('Resep belum diatur')
                    ->icon('heroicon-o-beaker')
                    ->iconColor('warning')
                    ->compact();

                $url = $this->link(ProductManagement::class, ['tableSearch' => $product->name]);

                if (! $url) {
                    return $card->schema([]);
                }

                return $card->schema([
                    Actions::make([
                        Action::make("recipe_{$product->id}")
                            ->label('Atur Resep')
                            ->icon('heroicon-m-arrow-right')
                            ->iconPosition(IconPosition::After)
                            ->color('warning')
                            ->button()
                            ->outlined()
                            ->size('sm')
                            ->url($url),
                    ]),
                ]);
            })
            ->values()
            ->all();
    }

    /**
     * Kartu akses cepat. Hanya halaman yang boleh diakses user yang ditampilkan.
     *
     * @return array<int, Section>
     */
    protected function quickLinkCards(): array
    {
        $links = [
            [
                'page' => ProductManagement::class,
                'label' => 'Manajemen Produk',
                'description' => 'Kelola produk, harga, dan resep bahan.',
                'icon' => 'heroicon-o-building-storefront',
                'color' => 'primary',
            ],
            [
                'page' => StockManagement::class,
                'label' => 'Stock Management',
                'description' => 'Pantau dan tambah stok bahan baku.',
                'icon' => 'heroicon-o-cube',
                'color' => 'info',
            ],
            [
                'page' => SalesDashboard::class,
                'label' => 'Laporan Penjualan',
                'description' => 'Lihat tren, produk terlaris, dan transaksi.',
                'icon' => 'heroicon-o-chart-bar',
                'color' => 'success',
            ],
        ];

        return collect($links)
            ->filter(fn (array $link): bool => $link['page']::canAccess())
            ->map(fn (array $link): Section => Section::make($link['label'])
                ->description($link['description'])
                ->icon($link['icon'])
                ->iconColor($link['color'])
                ->compact()
                ->schema([
                    Actions::make([
                        Action::make('open' . class_basename($link['page']))
                            ->label('Buka')
                            ->icon('heroicon-m-arrow-right')
                            ->iconPosition(IconPosition::After)
                            ->color($link['color'])
                            ->button()
                            ->outlined()
                            ->size('sm')
                            ->url($link['page']::getUrl()),
                    ]),
                ]))
            ->values()
            ->all();
    }
}

    /**
     * Data kartu penjualan hari ini (WIB). Omzet hanya dari transaksi "completed".
     */
    