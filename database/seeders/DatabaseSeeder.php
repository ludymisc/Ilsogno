<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            StockSeeder::class,
            ProductSeeder::class,
            ProductRecipeSeeder::class, 
            TransactionSeeder::class,
            TransactionItemSeeder::class
        ]);
    }
}