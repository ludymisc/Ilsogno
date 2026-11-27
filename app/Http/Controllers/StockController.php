<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999.999'],
            'unit' => ['required', 'string', 'max:20'],
        ]);

        Stock::create($validated);

        return back()->with('status', 'Stok berhasil ditambahkan.');
    }
}