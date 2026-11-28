<?php

namespace Database\Seeders;

use App\Services\SalesReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransactionItemSeeder extends Seeder
{
    public function run(): void
    {
        $transactions = DB::table('transaction')
            ->where('status', SalesReport::COUNTED_STATUS)
            ->get(['id', 'created_at']);

        $products = DB::table('products')
            ->where('is_active', true)
            ->get(['id', 'price']);

        if ($transactions->isEmpty()) {
            $this->command->warn('Tidak ada transaksi completed. Jalankan TransactionSeeder dulu.');

            return;
        }

        if ($products->isEmpty()) {
            $this->command->warn('Tidak ada produk aktif. Jalankan ProductSeeder dulu.');

            return;
        }

        $itemRows = [];
        $totals = [];

        foreach ($transactions as $trx) {
            $maxItems = min(4, $products->count());
            $count = random_int(1, $maxItems);
            $picked = $products->random($count);

            $sum = 0.0;

            foreach ($picked as $product) {
                $qty = random_int(1, 3);
                $unitPrice = (float) $product->price;
                $subtotal = round($qty * $unitPrice, 2);
                $sum += $subtotal;

                $itemRows[] = [
                    'transaction_id' => $trx->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'created_at' => $trx->created_at,
                    'updated_at' => $trx->created_at,
                ];
            }

            $totals[$trx->id] = round($sum, 2);
        }

        // Insert item dalam batch agar tidak terlalu banyak binding sekaligus
        foreach (array_chunk($itemRows, 500) as $chunk) {
            DB::table('transaction_items')->insert($chunk);
        }

        // Update total_amount per transaksi, konsisten dengan sum(subtotal)
        foreach ($totals as $id => $sum) {
            DB::table('transaction')->where('id', $id)->update(['total_amount' => $sum]);
        }

        $this->command->info(sprintf(
            'TransactionItemSeeder: %d item untuk %d transaksi completed.',
            count($itemRows),
            count($totals),
        ));
    }
}