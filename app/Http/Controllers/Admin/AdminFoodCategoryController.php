<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FoodCategory;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminFoodCategoryController extends Controller
{
    public function index()
    {
        return view('admin.categories.index', [
            'categories' => FoodCategory::withCount('surplusReports')->orderBy('name')->paginate(15),
        ]);
    }

    public function create()
    {
        return view('admin.categories.form', ['category' => new FoodCategory(), 'isEdit' => false]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:food_categories,name'],
            'base_retribution_rate_per_kg' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $category = FoodCategory::create($data);
        Audit::record($request, 'admin', 'food_category_created', ['category_id' => $category->id]);

        return redirect()->route('admin.categories.index')->with('status', 'Kategori makanan berhasil ditambahkan.');
    }

    public function edit(FoodCategory $foodCategory)
    {
        return view('admin.categories.form', ['category' => $foodCategory, 'isEdit' => true]);
    }

    public function update(Request $request, FoodCategory $foodCategory)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('food_categories', 'name')->ignore($foodCategory->id)],
            'base_retribution_rate_per_kg' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $foodCategory->update($data);
        Audit::record($request, 'admin', 'food_category_updated', ['category_id' => $foodCategory->id]);

        return redirect()->route('admin.categories.index')->with('status', 'Kategori makanan berhasil diperbarui.');
    }

    public function destroy(Request $request, FoodCategory $foodCategory)
    {
        if ($foodCategory->surplusReports()->exists()) {
            return back()->withErrors(['category' => 'Kategori tidak dapat dihapus karena sudah digunakan dalam laporan. Ubah nama atau tarifnya saja.']);
        }

        Audit::record($request, 'admin', 'food_category_deleted', ['category_id' => $foodCategory->id, 'name' => $foodCategory->name]);
        $foodCategory->delete();

        return redirect()->route('admin.categories.index')->with('status', 'Kategori berhasil dihapus.');
    }
}
