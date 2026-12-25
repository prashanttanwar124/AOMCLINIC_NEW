<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Size;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MedicineController extends Controller
{
    /**
     * Search medicine variations dynamically.
     */
    public function search(Request $request): JsonResponse
    {
        $query = (string) $request->query('query', '');

        $stocksQuery = MedicineStock::query()
            ->with(['medicine', 'category', 'size']);

        if (filled($query)) {
            $cleanQuery = str_replace('|', ' ', $query);
            $words = array_slice(
                preg_split('/\s+/', trim($cleanQuery), -1, PREG_SPLIT_NO_EMPTY) ?: [],
                0,
                8,
            );

            foreach ($words as $word) {
                $escapedWord = addcslashes($word, '%_\\');

                $stocksQuery->where(function ($q) use ($escapedWord) {
                    $q->whereHas('medicine', function ($qm) use ($escapedWord) {
                        $qm->where('name', 'like', "%{$escapedWord}%");
                    })
                        ->orWhereHas('category', function ($qc) use ($escapedWord) {
                            $qc->where('name', 'like', "%{$escapedWord}%");
                        })
                        ->orWhereHas('size', function ($qs) use ($escapedWord) {
                            $qs->where('name', 'like', "%{$escapedWord}%");
                        });
                });
            }
        }

        $stocks = $stocksQuery->limit(30)->get();

        $results = $stocks->map(function ($stock) {
            $medicineName = $stock->medicine?->name ?? '';
            $label = trim(strtoupper($medicineName).' | '.($stock->category?->name ?? '').' | '.($stock->size?->name ?? ''));

            return [
                'id' => "{$stock->medicine_id} | {$stock->category_id} | {$stock->size_id}",
                'label' => $label,
                'name' => $medicineName,
                'category' => $stock->category?->name ?? '',
                'sizeName' => $stock->size?->name ?? '',
                'stock' => $stock->quantity,
            ];
        });

        return response()->json($results);
    }

    /**
     * Show the medicines ledger and config lists.
     */
    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $stockStatus = $request->query('stock_status');
        $categoryId = $request->query('category_id');
        $sizeId = $request->query('size_id');

        $namesQuery = Medicine::query()
            ->select('name')
            ->when(filled($search), function ($q) use ($search) {
                $trimmed = trim((string) $search);
                $words = array_slice(
                    preg_split('/[\s|,]+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [],
                    0,
                    8,
                );

                foreach ($words as $word) {
                    $escapedWord = addcslashes($word, '%_\\');

                    $q->where(function ($sub) use ($escapedWord) {
                        $sub->where('name', 'like', "%{$escapedWord}%")
                            ->orWhereHas('stocks.category', function ($qc) use ($escapedWord) {
                                $qc->where('name', 'like', "%{$escapedWord}%");
                            })
                            ->orWhereHas('stocks.size', function ($qs) use ($escapedWord) {
                                $qs->where('name', 'like', "%{$escapedWord}%");
                            });
                    });
                }
            })
            ->when(
                $stockStatus === 'out_of_stock' && ! filled($categoryId) && ! filled($sizeId),
                function ($q) {
                    $q->where(function ($sub) {
                        $sub->whereDoesntHave('stocks')
                            ->orWhereHas('stocks', function ($qs) {
                                $qs->where('quantity', '<=', 0);
                            });
                    });
                },
                function ($q) use ($categoryId, $sizeId, $stockStatus) {
                    $hasVariationFilter = filled($categoryId)
                        || filled($sizeId)
                        || in_array($stockStatus, ['out_of_stock', 'low_stock', 'in_stock'], true);

                    if (! $hasVariationFilter) {
                        return;
                    }

                    $q->whereHas('stocks', function ($qs) use ($categoryId, $sizeId, $stockStatus) {
                        if (filled($categoryId)) {
                            $qs->where('category_id', (int) $categoryId);
                        }

                        if (filled($sizeId)) {
                            $qs->where('size_id', (int) $sizeId);
                        }

                        if ($stockStatus === 'out_of_stock') {
                            $qs->where('quantity', '<=', 0);
                        } elseif ($stockStatus === 'low_stock') {
                            $qs->whereBetween('quantity', [1, 9]);
                        } elseif ($stockStatus === 'in_stock') {
                            $qs->where('quantity', '>=', 10);
                        }
                    });
                }
            );

        $paginatedNames = $namesQuery->groupBy('name')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $names = $paginatedNames->pluck('name')->toArray();

        $allVariations = $names === []
            ? collect()
            : MedicineStock::whereHas('medicine', function ($q) use ($names) {
                $q->whereIn('name', $names);
            })
                ->when(filled($categoryId), function ($q) use ($categoryId) {
                    $q->where('category_id', (int) $categoryId);
                })
                ->when(filled($sizeId), function ($q) use ($sizeId) {
                    $q->where('size_id', (int) $sizeId);
                })
                ->when($stockStatus === 'out_of_stock', function ($q) {
                    $q->where('quantity', '<=', 0);
                })
                ->when($stockStatus === 'low_stock', function ($q) {
                    $q->whereBetween('quantity', [1, 9]);
                })
                ->when($stockStatus === 'in_stock', function ($q) {
                    $q->where('quantity', '>=', 10);
                })
                ->with(['medicine', 'category', 'size'])
                ->get();

        $paginatedNames->getCollection()->transform(function ($item) use ($allVariations) {
            $name = $item->name;
            $variations = $allVariations->filter(function ($v) use ($name) {
                return $v->medicine?->name === $name;
            })->values();
            $totalQuantity = $variations->sum('quantity');

            return [
                'id' => $variations->first()?->id,
                'name' => $name,
                'total_quantity' => $totalQuantity,
                'variations' => $variations->map(function ($v) use ($name) {
                    return [
                        'id' => $v->id,
                        'name' => $name,
                        'category_id' => $v->category_id,
                        'size_id' => $v->size_id,
                        'quantity' => $v->quantity,
                        'quantity_reduction' => $v->quantity_reduction,
                        'category' => $v->category,
                        'size' => $v->size,
                    ];
                }),
            ];
        });

        $medicines = $paginatedNames;

        $stockSummary = MedicineStock::query()
            ->selectRaw('
                COUNT(*) as total_variations,
                COALESCE(SUM(quantity), 0) as total_units,
                SUM(CASE WHEN quantity >= 10 THEN 1 ELSE 0 END) as in_stock_count,
                SUM(CASE WHEN quantity BETWEEN 1 AND 9 THEN 1 ELSE 0 END) as low_stock_count,
                SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock_count
            ')
            ->first();

        $summary = [
            'totalMedicines' => Medicine::query()->distinct('name')->count('name'),
            'totalVariations' => (int) ($stockSummary?->total_variations ?? 0),
            'totalUnits' => (int) ($stockSummary?->total_units ?? 0),
            'inStockCount' => (int) ($stockSummary?->in_stock_count ?? 0),
            'lowStockCount' => (int) ($stockSummary?->low_stock_count ?? 0),
            'outOfStockCount' => (int) ($stockSummary?->out_of_stock_count ?? 0),
        ];

        return Inertia::render('admin/Medicines', [
            'medicines' => $medicines,
            'categories' => fn () => Category::withCount('stocks')->orderBy('name')->get(),
            'sizes' => fn () => Size::withCount('stocks')->orderBy('name')->get(),
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'stock_status' => $stockStatus,
                'category_id' => $categoryId ? (int) $categoryId : null,
                'size_id' => $sizeId ? (int) $sizeId : null,
            ],
        ]);
    }

    /**
     * Store new medicine variations.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'variations' => ['required', 'array', 'min:1'],
            'variations.*.category_id' => ['required', 'exists:categories,id'],
            'variations.*.size_id' => ['required', 'exists:sizes,id'],
            'variations.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($validated): void {
            $medicine = Medicine::firstOrCreate([
                'name' => trim($validated['name']),
            ]);

            foreach ($validated['variations'] as $variation) {
                $existingStock = MedicineStock::query()
                    ->where('medicine_id', $medicine->id)
                    ->where('category_id', $variation['category_id'])
                    ->where('size_id', $variation['size_id'])
                    ->lockForUpdate()
                    ->first();

                if ($existingStock !== null) {
                    $existingStock->update([
                        'quantity' => $variation['quantity'],
                    ]);
                } else {
                    MedicineStock::create([
                        'medicine_id' => $medicine->id,
                        'category_id' => $variation['category_id'],
                        'size_id' => $variation['size_id'],
                        'quantity' => $variation['quantity'],
                        'quantity_reduction' => 1,
                    ]);
                }
            }
        });

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Medicine variation(s) created successfully.',
        ]);
    }

    /**
     * Update quantity for a specific variation.
     */
    public function updateQuantity(Request $request, MedicineStock $medicine): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer'],
        ]);

        $medicine->update([
            'quantity' => $validated['quantity'],
        ]);

        $medicineName = $medicine->medicine?->name ?? '';

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "Quantity for {$medicineName} updated successfully.",
        ]);
    }

    /**
     * Delete a medicine variation.
     */
    public function destroy(MedicineStock $medicine): RedirectResponse
    {
        $name = $medicine->medicine?->name ?? '';

        $medicine->delete();

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "Medicine variation {$name} deleted successfully.",
        ]);
    }

    /**
     * Add a category configuration option.
     */
    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:categories,name'],
        ]);

        Category::create([
            'name' => $validated['name'],
        ]);

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Category option added successfully.',
        ]);
    }

    /**
     * Update a category option.
     */
    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:categories,name,'.$category->id],
        ]);

        $category->update([
            'name' => $validated['name'],
        ]);

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Category option updated successfully.',
        ]);
    }

    /**
     * Delete a category option.
     */
    public function destroyCategory(Category $category): RedirectResponse
    {
        $name = $category->name;

        $inUse = DB::transaction(function () use ($category): bool {
            $lockedCategory = Category::query()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if ($lockedCategory->stocks()->exists()) {
                return true;
            }

            $lockedCategory->delete();

            return false;
        });

        if ($inUse) {
            $message = "Cannot delete category {$name} because it is used by existing medicine stock variations.";

            return redirect()->back()
                ->withErrors(['category' => $message])
                ->with('toast', [
                    'type' => 'error',
                    'message' => $message,
                ]);
        }

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "Category option {$name} removed successfully.",
        ]);
    }

    /**
     * Add a size configuration option.
     */
    public function storeSize(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:sizes,name'],
        ]);

        Size::create([
            'name' => $validated['name'],
        ]);

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Size option added successfully.',
        ]);
    }

    /**
     * Update a size option.
     */
    public function updateSize(Request $request, Size $size): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:sizes,name,'.$size->id],
        ]);

        $size->update([
            'name' => $validated['name'],
        ]);

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Size option updated successfully.',
        ]);
    }

    /**
     * Delete a size option.
     */
    public function destroySize(Size $size): RedirectResponse
    {
        $name = $size->name;

        $inUse = DB::transaction(function () use ($size): bool {
            $lockedSize = Size::query()
                ->lockForUpdate()
                ->findOrFail($size->id);

            if ($lockedSize->stocks()->exists()) {
                return true;
            }

            $lockedSize->delete();

            return false;
        });

        if ($inUse) {
            $message = "Cannot delete size {$name} because it is used by existing medicine stock variations.";

            return redirect()->back()
                ->withErrors(['size' => $message])
                ->with('toast', [
                    'type' => 'error',
                    'message' => $message,
                ]);
        }

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => "Size option {$name} removed successfully.",
        ]);
    }
}
