<div class="il-ov">
    <section class="il-hero">
        <svg class="il-smoke" viewBox="0 0 100 160" fill="none" stroke="#fff" stroke-width="20" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"></svg>
            <path d="M70 12C30 20 25 45 55 58 85 72 25 85 35 118c4 14 14 22 22 26"/>
        </svg>

        <span class="il-hero-label">Penjualan hari ini</span>
        <div class="il-hero-big">Rp {{ $total }}</div>
        <div class="il-hero-meta">
            @if ($delta !== null)
                <span class="il-delta">{{ $delta >= 0 ? '+' : '' }}{{ $delta }}% dari kemarin</span>
            @endif
            <span>{{ $count }} transaksi</span>
        </div>

        <div class="il-hero-acts">
            @if ($inputUrl)
                <a class="il-btn il-btn-solid" href="{{ $inputUrl }}">Input Pesanan</a>
            @endif
            @if ($reportUrl)
                <a class="il-btn il-btn-line" href="{{ $reportUrl }}">Lihat laporan penjualan</a>
            @endif
        </div>
    </section>

    <div class="il-two">
        <section class="il-card">
            <h3>Produk terlaris</h3>
            <p class="il-sub">Jumlah terjual hari ini</p>

            @forelse ($top as $row)
                <div class="il-bar">
                    <span>{{ $row['name'] }}</span>
                    <em>{{ $row['qty'] }}</em>
                    <div class="il-track"><i style="width: {{ $row['pct'] }}%"></i></div>
                </div>
            @empty
                <p class="il-empty">Belum ada penjualan hari ini.</p>
            @endforelse
        </section>

        <section class="il-card">
            <h3>Transaksi terbaru</h3>
            <p class="il-sub">Tunai dan QRIS</p>

            @forelse ($recent as $trx)
                <div class="il-row">
                    <div class="il-row-main">
                        <b>{{ $trx['title'] }}</b>
                        <small>{{ $trx['time'] }} WIB</small>
                    </div>
                    <span class="il-tag">{{ $trx['method'] }}</span>
                    <span class="il-amt">{{ $trx['amount'] }}</span>
                </div>
            @empty
                <p class="il-empty">Belum ada transaksi hari ini.</p>
            @endforelse
        </section>
    </div>
</div>