<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

/**
 * Leader-only product management (PROD-1, PROD-2). No delete — a product is
 * either active or inactive (PROD-4: deactivating never deletes historical
 * knowledge/conversation links). Org-scoped automatically via
 * BelongsToOrganization/OrganizationScope on the Product model, including
 * route-model binding — a product belonging to another organization 404s
 * before it ever reaches these methods.
 */
class ProductController extends Controller
{
    public function index(Request $request)
    {
        return response()->json([
            'products' => Product::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'provider_reference' => ['nullable', 'string', 'max:255'],
            'product_code' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'effective_date' => ['nullable', 'date'],
        ]);

        $product = Product::create($data + ['status' => 'active']);

        return response()->json(['product' => $product], 201);
    }

    public function update(Request $request, Product $product)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'provider_reference' => ['nullable', 'string', 'max:255'],
            'product_code' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'effective_date' => ['nullable', 'date'],
        ]);

        $product->update($data);

        return response()->json(['product' => $product]);
    }

    public function activate(Product $product)
    {
        $product->update(['status' => 'active']);

        return response()->json(['product' => $product]);
    }

    public function deactivate(Product $product)
    {
        $product->update(['status' => 'inactive']);

        return response()->json(['product' => $product]);
    }
}
