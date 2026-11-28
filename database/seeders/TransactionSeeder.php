<?php

namespace Database\Seeders;

use App\Services\SalesReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransactionSeeder extends Seeder
{
    public function run(): void
    {
        $userIds = DB::table('users')->pluck('id')->all();

        if (empty($userIds)) {
            $this->command->warn('Tidak ada user. Jalankan UserSeeder dulu sebelum TransactionSeeder.');

            return;
        }

        // ~70% completed, sisanya status lain (tidak masuk laporan)
        $statuses = [
            'completed', 'completed', 'completed', 'completed', 'completed',
            'completed', 'completed','cancelled',
        ];

        $payments = ['cash', 'qris'];

        $rows = [];
        $start = now()->subDays(45)->startOfDay();

        // --- 1. Transaksi acak 45 hari terakhir ---
        for ($i = 1; $i <= 200; $i++) {
            $created = (clone $start)->addMinutes(random_int(0, 45 * 24 * 60 - 1));
            $status = $statuses[array_rand($statuses)];

            $rows[] = [
                'transaction_code' => 'TRX-' . $created->format('Ymd') . '-A' . str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                'user_id' => $userIds[array_rand($userIds)],
                // completed akan diisi ulang oleh TransactionItemSeeder
                'total_amount' => $status === SalesReport::COUNTED_STATUS
                    ? 0
                    : random_int(20000, 250000),
                'payment_method' => $payments[array_rand($payments)],
                'status' => $status,
                'created_at' => $created,
                'updated_at' => $created,
            ];
        }

        // --- 2. Jaminan data untuk filter default (hari ini & kemarin) ---
        $guaranteed = [
            ['day' => now(),        'count' => 12, 'prefix' => 'T'],
            ['day' => now()->subDay(), 'count' => 8,  'prefix' => 'Y'],
        ];

        foreach ($guaranteed as $group) {
            for ($j = 1; $j <= $group['count']; $j++) {
                $created = $group['day']->copy()->setTime(
                    random_int(8, 21),
                    random_int(0, 59),
                    random_int(0, 59),
                );

                $rows[] = [
                    'transaction_code' => 'TRX-' . $created->format('Ymd') . '-' . $group['prefix'] . str_pad((string) $j, 3, '0', STR_PAD_LEFT),
                    'user_id' => $userIds[array_rand($userIds)],
                    'total_amount' => 0, // pasti completed, diisi oleh item seeder
                    'payment_method' => $payments[array_rand($payments)],
                    'status' => SalesReport::COUNTED_STATUS,
                    'created_at' => $created,
                    'updated_at' => $created,
                ];
            }
        }

        DB::table('transaction')->insert($rows);

        $this->command->info(sprintf(
            'TransactionSeeder: %d transaksi dibuat (%d completed).',
            count($rows),
            collect($rows)->where('status', SalesReport::COUNTED_STATUS)->count(),
        ));
    }
}