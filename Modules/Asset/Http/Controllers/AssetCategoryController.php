<?php

namespace Modules\Asset\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Asset\Entities\AssetCategory;
use Modules\Asset\Http\Requests\SaveAssetCategoryRequest;

class AssetCategoryController extends Controller
{
    private function findOwn(int $id): AssetCategory
    {
        return AssetCategory::query()->where('company_id', auth()->user()->company_id)->findOrFail($id);
    }

    public function index()
    {
        $categories = AssetCategory::query()
            ->where('company_id', auth()->user()->company_id)
            ->withCount('assets')
            ->orderBy('name')
            ->get(['id', 'name']);

        return apiResponse(data: $categories->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'assets_count' => $c->assets_count,
        ])->values());
    }

    public function store(SaveAssetCategoryRequest $request)
    {
        $category = AssetCategory::create([
            'company_id' => auth()->user()->company_id,
            'name' => trim($request->input('name')),
        ]);

        return apiResponse(
            data: ['id' => $category->id, 'name' => $category->name, 'assets_count' => 0],
            message: 'Category added successfully',
            statusCode: 201
        );
    }

    public function update(SaveAssetCategoryRequest $request, int $id)
    {
        $category = $this->findOwn($id);
        $category->update(['name' => trim($request->input('name'))]);

        return apiResponse(
            data: ['id' => $category->id, 'name' => $category->name],
            message: 'Category updated successfully'
        );
    }

    public function destroy(int $id)
    {
        $category = $this->findOwn($id);

        if ($category->assets()->exists()) {
            throw ValidationException::withMessages([
                'category' => ['This category still has assets. Move or delete them first.'],
            ]);
        }

        $category->delete();

        return apiResponse(data: null, message: 'Category deleted successfully');
    }
}
