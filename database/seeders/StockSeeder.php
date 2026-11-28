<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StockSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $data = [
            ['name' => 'Biji Kopi Arabika', 'quantity' => 25000, 'unit' => 'gram'],
            ['name' => 'Biji Kopi Robusta', 'quantity' => 18000, 'unit' => 'gram'],
            ['name' => 'Susu Segar Full Cream', 'quantity' => 40000, 'unit' => 'ml'],
            ['name' => 'Susu UHT Cokelat', 'quantity' => 30000, 'unit' => 'ml'],
            ['name' => 'Gula Pasir', 'quantity' => 15000, 'unit' => 'gram'],
            ['name' => 'Gula Aren Cair', 'quantity' => 8000, 'unit' => 'ml'],
            ['name' => 'Sirup Vanila', 'quantity' => 5000, 'unit' => 'ml'],
            ['name' => 'Sirup Caramel', 'quantity' => 5000, 'unit' => 'ml'],
            ['name' => 'Sirup Hazelnut', 'quantity' => 4000, 'unit' => 'ml'],
            ['name' => 'Bubuk Matcha', 'quantity' => 3000, 'unit' => 'gram'],
            ['name' => 'Bubuk Cokelat', 'quantity' => 6000, 'unit' => 'gram'],
            ['name' => 'Teh Hitam', 'quantity' => 2500, 'unit' => 'gram'],
            ['name' => 'Creamer Bubuk', 'quantity' => 7000, 'unit' => 'gram'],
            ['name' => 'Es Batu', 'quantity' => 50000, 'unit' => 'gram'],
            ['name' => 'Cup Plastik 16oz', 'quantity' => 1200, 'unit' => 'pcs'],
            ['name' => 'Cup Plastik 22oz', 'quantity' => 900, 'unit' => 'pcs'],
            ['name' => 'Lid Cup', 'quantity' => 2000, 'unit' => 'pcs'],
            ['name' => 'Sedotan Kertas', 'quantity' => 2500, 'unit' => 'pcs'],
            ['name' => 'Tissue', 'quantity' => 3000, 'unit' => 'pcs'],
            ['name' => 'Croissant Frozen', 'quantity' => 300, 'unit' => 'pcs'],
            ['name' => 'Donat Frozen', 'quantity' => 400, 'unit' => 'pcs'],
            ['name' => 'Roti Tawar', 'quantity' => 150, 'unit' => 'pcs'],
            ['name' => 'Keju Cheddar', 'quantity' => 4000, 'unit' => 'gram'],
            ['name' => 'Selai Stroberi', 'quantity' => 3500, 'unit' => 'gram'],
            ['name' => 'Whipped Cream', 'quantity' => 6000, 'unit' => 'ml'],
        ];

        DB::table('stocks')->insert(array_map(fn ($row) => $row + [
            'created_at' => $now,
            'updated_at' => $now,
        ], $data));
    }
}