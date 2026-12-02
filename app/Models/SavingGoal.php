<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavingGoal extends Model
{
    protected $fillable = [
        'name',
        'target_amount',
        'saved_amount',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'saved_amount' => 'decimal:2',
        ];
    }

    /** Persentase tercapai (0 sampai 100). */
    public function progress(): float
    {
        $target = (float) $this->target_amount;

        return $target > 0 ? min(100, ((float) $this->saved_amount / $target) * 100) : 0.0;
    }
}