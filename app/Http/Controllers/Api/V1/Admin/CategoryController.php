<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        // Bentuk {success, data} dipakai juga oleh form produk (F04)
        return [
            'success' => true,
            'data' => Category::where('is_active', true)
                ->withCount(['products' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('name')->get(),
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:categories,name',
            'description' => 'nullable|string|max:500',
        ]);

        return response()->json(Category::create($data)->refresh(), 201);
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100|unique:categories,name,'.$category->id,
            'description' => 'nullable|string|max:500',
        ]);
        $category->update($data);

        return $category;
    }

    public function destroy(Category $category)
    {
        $count = $category->products()->where('is_active', true)->count();
        if ($count > 0) {
            return response()->json([
                'message' => "Kategori '{$category->name}' masih memiliki {$count} produk. Pindahkan produk ke kategori lain terlebih dahulu.",
            ], 409);
        }
        $category->delete();

        return ['message' => 'Kategori dihapus'];
    }
}
