<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // Data contoh. Aman dijalankan berulang kali.
    public function run(): void
    {
        $drink = Category::firstOrCreate(['name' => 'Minuman']);
        $tool = Category::firstOrCreate(['name' => 'Alat Seduh']);

        foreach ([
            [$drink, 'Matcha Uji Ceremonial', 145000, 14, 100],
            [$drink, 'Kopi Gayo Arabica 250g', 92000, 1, 250],
            [$tool, 'V60 Ceramic Dripper', 115000, 8, 400],
            [$tool, 'Tumbler Termos 500ml', 189000, 0, 350],
        ] as [$category, $name, $price, $stock, $weight_grams]) {
            $category->products()->firstOrCreate(['name' => $name], compact('price', 'stock', 'weight_grams'));
        }
    }
}
