<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $data = [
            ['name' => 'Espresso', 'sku' => 'BEV-001', 'price' => 18000, 'description' => 'Espresso single shot dari biji arabika.', 'is_active' => true],
            ['name' => 'Americano', 'sku' => 'BEV-002', 'price' => 22000, 'description' => 'Espresso dengan air panas.', 'is_active' => true],
            ['name' => 'Iced Americano', 'sku' => 'BEV-003', 'price' => 24000, 'description' => 'Americano dingin dengan es batu.', 'is_active' => true],
            ['name' => 'Cappuccino', 'sku' => 'BEV-004', 'price' => 28000, 'description' => 'Espresso, susu, dan foam susu.', 'is_active' => true],
            ['name' => 'Iced Cappuccino', 'sku' => 'BEV-005', 'price' => 30000, 'description' => 'Cappuccino versi dingin.', 'is_active' => true],
            ['name' => 'Caffe Latte', 'sku' => 'BEV-006', 'price' => 28000, 'description' => 'Espresso dengan susu steamed.', 'is_active' => true],
            ['name' => 'Iced Latte', 'sku' => 'BEV-007', 'price' => 30000, 'description' => 'Latte dingin dengan es.', 'is_active' => true],
            ['name' => 'Caramel Macchiato', 'sku' => 'BEV-008', 'price' => 35000, 'description' => 'Latte dengan sirup caramel.', 'is_active' => true],
            ['name' => 'Vanilla Latte', 'sku' => 'BEV-009', 'price' => 33000, 'description' => 'Latte dengan sirup vanila.', 'is_active' => true],
            ['name' => 'Hazelnut Latte', 'sku' => 'BEV-010', 'price' => 33000, 'description' => 'Latte dengan sirup hazelnut.', 'is_active' => true],
            ['name' => 'Kopi Susu Gula Aren', 'sku' => 'BEV-011', 'price' => 25000, 'description' => 'Kopi susu dengan gula aren.', 'is_active' => true],
            ['name' => 'Iced Kopi Susu Gula Aren', 'sku' => 'BEV-012', 'price' => 27000, 'description' => 'Kopi susu gula aren dingin.', 'is_active' => true],
            ['name' => 'Mocha', 'sku' => 'BEV-013', 'price' => 34000, 'description' => 'Latte dengan cokelat.', 'is_active' => true],
            ['name' => 'Iced Mocha', 'sku' => 'BEV-014', 'price' => 36000, 'description' => 'Mocha versi dingin.', 'is_active' => true],
            ['name' => 'Matcha Latte', 'sku' => 'BEV-015', 'price' => 32000, 'description' => 'Matcha dengan susu.', 'is_active' => true],
            ['name' => 'Iced Matcha Latte', 'sku' => 'BEV-016', 'price' => 34000, 'description' => 'Matcha latte dingin.', 'is_active' => true],
            ['name' => 'Chocolate', 'sku' => 'BEV-017', 'price' => 30000, 'description' => 'Minuman cokelat panas.', 'is_active' => true],
            ['name' => 'Iced Chocolate', 'sku' => 'BEV-018', 'price' => 32000, 'description' => 'Minuman cokelat dingin.', 'is_active' => true],
            ['name' => 'Teh Tarik', 'sku' => 'BEV-019', 'price' => 23000, 'description' => 'Teh dengan susu.', 'is_active' => true],
            ['name' => 'Lemon Tea', 'sku' => 'BEV-020', 'price' => 20000, 'description' => 'Teh dengan lemon.', 'is_active' => true],
            ['name' => 'Croissant Butter', 'sku' => 'FOD-001', 'price' => 22000, 'description' => 'Croissant mentega.', 'is_active' => true],
            ['name' => 'Croissant Cokelat', 'sku' => 'FOD-002', 'price' => 25000, 'description' => 'Croissant isi cokelat.', 'is_active' => true],
            ['name' => 'Donat Gula', 'sku' => 'FOD-003', 'price' => 15000, 'description' => 'Donat taburan gula.', 'is_active' => true],
            ['name' => 'Donat Cokelat', 'sku' => 'FOD-004', 'price' => 18000, 'description' => 'Donat dengan topping cokelat.', 'is_active' => true],
            ['name' => 'Roti Bakar Keju', 'sku' => 'FOD-005', 'price' => 20000, 'description' => 'Roti bakar isi keju.', 'is_active' => true],
            ['name' => 'Roti Bakar Stroberi', 'sku' => 'FOD-006', 'price' => 20000, 'description' => 'Roti bakar isi selai stroberi.', 'is_active' => true],
            ['name' => 'Sandwich Keju', 'sku' => 'FOD-007', 'price' => 26000, 'description' => 'Sandwich isi keju.', 'is_active' => true],
            ['name' => 'Affogato', 'sku' => 'BEV-021', 'price' => 38000, 'description' => 'Espresso dengan es krim.', 'is_active' => false],
        ];

        DB::table('products')->insert(array_map(fn ($row) => $row + [
            'created_at' => $now,
            'updated_at' => $now,
        ], $data));
    }
}