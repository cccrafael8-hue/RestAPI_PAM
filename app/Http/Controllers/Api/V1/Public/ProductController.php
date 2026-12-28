<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\Product;

class ProductController extends Controller
{
    public function index()
    {
        // Harga dikirim sebagai angka bulat agar mudah dihitung di keranjang
        return Product::where('is_active', true)->orderBy('id')->get()->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => (int) $p->price,
            'stock' => $p->stock,
        ]);
    }
}
