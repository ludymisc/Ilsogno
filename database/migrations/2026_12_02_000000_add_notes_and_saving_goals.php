<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_entries', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('description');
        });

        Schema::create('saving_goals', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->decimal('target_amount', 15, 2);
            $table->decimal('saved_amount', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saving_goals');

        Schema::table('cash_entries', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }
};