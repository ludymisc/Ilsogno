<div class="il-cf">
    <div class="il-cf-top">
        <div>
            <h2 class="il-cf-title">Ringkasan Keuangan</h2>
            <p class="il-cf-sub">Penjualan kasir ditambah catatan arus kas, periode {{ $periodLabel }}.</p>
        </div>

        <x-filament::input.wrapper class="il-cf-month">
            <x-filament::input.select wire:model.live="month">
                @foreach ($monthOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>

    {{-- Kartu ringkasan --}}
    <div class="il-cf-cards">
        @foreach ($cards as $card)
            <section class="il-cf-card">
                <div class="il-cf-card-head">
                    <span>{{ $card['label'] }}</span>
                    <span class="il-cf-icon">
                        <x-filament::icon :icon="$card['icon']" class="h-5 w-5" />
                    </span>
                </div>

                <div class="il-cf-amount">{{ $card['value'] }}</div>

                <div class="il-cf-meta">
                    @if ($card['pill'])
                        <span class="il-cf-pill {{ $card['pill']['good'] ? 'is-good' : 'is-bad' }}">
                            {{ $card['pill']['text'] }}
                        </span>
                    @endif
                    <span>{{ $card['note'] }}</span>
                </div>
            </section>
        @endforeach
    </div>

    {{-- Arus uang + budgeting --}}
    <div class="il-cf-row il-cf-row-flow">
        <section class="il-cf-panel">
            <div class="il-cf-panel-head">
                <h3>Arus Uang</h3>
                <div class="il-cf-legend">
                    <span><i class="il-cf-dot is-income"></i>Pemasukan</span>
                    <span><i class="il-cf-dot is-expense"></i>Pengeluaran</span>
                </div>
            </div>

            @if ($hasFlow)
                <div class="il-cf-chart">
                    <div class="il-cf-yaxis">
                        @foreach ($yTicks as $tick)
                            <span>{{ $tick }}</span>
                        @endforeach
                    </div>

                    <div class="il-cf-bars">
                        @foreach ($flow as $col)
                            <div @class(['il-cf-col', 'is-current' => $col['current']])>
                                <div class="il-cf-pair">
                                    <div class="il-cf-bar is-income" style="height: {{ $col['income_pct'] }}%" title="Pemasukan {{ $col['income_fmt'] }}"></div>
                                    <div class="il-cf-bar is-expense" style="height: {{ $col['expense_pct'] }}%" title="Pengeluaran {{ $col['expense_fmt'] }}"></div>
                                </div>
                                <span class="il-cf-xlabel">{{ $col['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <p class="il-cf-empty">Belum ada pemasukan atau pengeluaran pada 7 bulan terakhir.</p>
            @endif
        </section>

                <section class="il-cf-panel">
            <div class="il-cf-panel-head">
                <h3>Budgeting</h3>
                <span class="il-cf-hint">Pengeluaran per kategori</span>
            </div>

            <div class="il-cf-budget">
                <ul class="il-cf-donut-legend">
                    @forelse ($donutItems as $item)
                        <li>
                            <i class="il-cf-dot" style="background: {{ $item['color'] }}"></i>
                            <span class="il-cf-donut-name">{{ $item['name'] }}</span>
                            <span class="il-cf-donut-pct">{{ $item['pct'] }}%</span>
                        </li>
                    @empty
                        <li class="il-cf-empty">Belum ada pengeluaran bulan ini.</li>
                    @endforelse
                </ul>

                <div class="il-cf-donut" style="background: {{ $donut }}">
                    <div class="il-cf-donut-hole">
                        <small>Total bulan ini</small>
                        <b>{{ $expenseTotal }}</b>
                    </div>
                </div>
            </div>
        </section>
    </div>

    {{-- Target tabungan + transaksi terbaru --}}
    <div class="il-cf-row il-cf-row-bottom">
        <section class="il-cf-panel">
            <div class="il-cf-panel-head">
                <h3>Target Tabungan</h3>
                <span class="il-cf-hint">Ubah lewat tombol Target Tabungan di atas</span>
            </div>

            @forelse ($goals as $goal)
                <div class="il-cf-goal">
                    <div class="il-cf-goal-head">
                        <span>{{ $goal['name'] }}</span>
                        <span class="il-cf-goal-money">{{ $goal['saved'] }} / {{ $goal['target'] }}</span>
                    </div>
                    <div class="il-cf-track">
                        <i style="width: {{ max($goal['pct'], 4) }}%">{{ $goal['pct'] }}%</i>
                    </div>
                </div>
            @empty
                <p class="il-cf-empty">Belum ada target tabungan.</p>
            @endforelse
        </section>

        <section class="il-cf-panel">
            <div class="il-cf-panel-head">
                <h3>Transaksi Terbaru</h3>
                <span class="il-cf-hint">Dari catatan arus kas</span>
            </div>

            @forelse ($recent as $row)
                <div class="il-cf-recent">
                    <div class="il-cf-recent-main">
                        <b>{{ $row['title'] }}</b>
                        <small>{{ $row['category'] }} · {{ $row['date'] }}</small>
                    </div>
                    <span class="il-cf-recent-amount {{ $row['income'] ? 'is-income' : 'is-expense' }}">
                        {{ $row['amount'] }}
                    </span>
                </div>
            @empty
                <p class="il-cf-empty">Belum ada catatan arus kas.</p>
            @endforelse
        </section>
    </div>
</div>