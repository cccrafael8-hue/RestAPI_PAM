<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    // Data contoh. Aman dijalankan berulang kali.
    public function run(): void
    {
        DB::table('roles')->insertOrIgnore(['name' => 'customer']);
        DB::table('users')->insertOrIgnore([
            'role_id' => DB::table('roles')->where('name', 'customer')->value('id'),
            'name' => 'Pembeli Demo',
            'email' => 'demo@nusamart.test',
        ]);

        $drink = Category::firstOrCreate(['name' => 'Minuman']);
        $tool = Category::firstOrCreate(['name' => 'Alat Seduh']);

        foreach ([
            [$drink, 'Matcha Uji Ceremonial', 145000, 14],
            [$drink, 'Kopi Gayo Arabica 250g', 92000, 1],
            [$tool, 'V60 Ceramic Dripper', 115000, 8],
            [$tool, 'Tumbler Termos 500ml', 189000, 0],
        ] as [$category, $name, $price, $stock]) {
            $category->products()->firstOrCreate(['name' => $name], compact('price', 'stock'));
        }
    }
}
