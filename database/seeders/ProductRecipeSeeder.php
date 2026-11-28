<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductRecipeSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        // Map SKU produk -> id
        $products = DB::table('products')->pluck('id', 'sku');
        // Map nama stock -> id
        $stocks = DB::table('stocks')->pluck('id', 'name');

        // [sku produk => [nama stock => quantity_per_unit]]
        $recipes = [
            'BEV-001' => ['Biji Kopi Arabika' => 18],
            'BEV-002' => ['Biji Kopi Arabika' => 18],
            'BEV-003' => ['Biji Kopi Arabika' => 18, 'Es Batu' => 150],
            'BEV-004' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 150],
            'BEV-005' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 120, 'Es Batu' => 150],
            'BEV-006' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 180],
            'BEV-007' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 150, 'Es Batu' => 150],
            'BEV-008' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 150, 'Sirup Caramel' => 20],
            'BEV-009' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 150, 'Sirup Vanila' => 20],
            'BEV-010' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 150, 'Sirup Hazelnut' => 20],
            'BEV-011' => ['Biji Kopi Robusta' => 20, 'Susu Segar Full Cream' => 120, 'Gula Aren Cair' => 25],
            'BEV-012' => ['Biji Kopi Robusta' => 20, 'Susu Segar Full Cream' => 120, 'Gula Aren Cair' => 25, 'Es Batu' => 150],
            'BEV-013' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 150, 'Bubuk Cokelat' => 15],
            'BEV-014' => ['Biji Kopi Arabika' => 18, 'Susu Segar Full Cream' => 150, 'Bubuk Cokelat' => 15, 'Es Batu' => 150],
            'BEV-015' => ['Bubuk Matcha' => 12, 'Susu Segar Full Cream' => 180],
            'BEV-016' => ['Bubuk Matcha' => 12, 'Susu Segar Full Cream' => 150, 'Es Batu' => 150],
            'BEV-017' => ['Bubuk Cokelat' => 30, 'Susu Segar Full Cream' => 150, 'Gula Pasir' => 10],
            'BEV-018' => ['Bubuk Cokelat' => 30, 'Susu Segar Full Cream' => 150, 'Gula Pasir' => 10, 'Es Batu' => 150],
            'BEV-019' => ['Teh Hitam' => 8, 'Susu UHT Cokelat' => 150, 'Gula Pasir' => 15],
            'BEV-020' => ['Teh Hitam' => 8, 'Gula Pasir' => 15, 'Es Batu' => 150],
            'BEV-021' => ['Biji Kopi Arabika' => 18, 'Whipped Cream' => 60],
            'FOD-001' => ['Croissant Frozen' => 1],
            'FOD-002' => ['Croissant Frozen' => 1, 'Bubuk Cokelat' => 10],
            'FOD-003' => ['Donat Frozen' => 1, 'Gula Pasir' => 8],
            'FOD-004' => ['Donat Frozen' => 1, 'Bubuk Cokelat' => 12],
            'FOD-005' => ['Roti Tawar' => 2, 'Keju Cheddar' => 20],
            'FOD-006' => ['Roti Tawar' => 2, 'Selai Stroberi' => 20],
            'FOD-007' => ['Roti Tawar' => 2, 'Keju Cheddar' => 25],
        ];

        // Kemasan per produk (dipakai untuk semua minuman) — masukkan juga sebagai recipe
        $packaging = [
            'Cup Plastik 16oz' => 1,
            'Lid Cup' => 1,
            'Sedotan Kertas' => 1,
        ];
        $packagingLarge = [
            'Cup Plastik 22oz' => 1,
            'Lid Cup' => 1,
            'Sedotan Kertas' => 1,
        ];

        $rows = [];

        foreach ($recipes as $sku => $ingredients) {
            $productId = $products[$sku] ?? null;
            if (! $productId) {
                continue;
            }

            // Tentukan kemasan berdasarkan prefix
            $isBeverage = str_starts_with($sku, 'BEV');
            $pack = $isBeverage ? $packaging : [];
            $all = $ingredients + $pack;

            foreach ($all as $stockName => $qty) {
                $stockId = $stocks[$stockName] ?? null;
                if (! $stockId) {
                    continue;
                }

                $rows[] = [
                    'product_id' => $productId,
                    'stock_id' => $stockId,
                    'quantity_per_unit' => $qty,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('product_recipes')->insert($rows);
    }
}