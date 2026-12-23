<?php

namespace Modules\Expense\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Expense\Entities\ExpenseCategory;
use Modules\Expense\Http\Requests\SaveExpenseCategoryRequest;
use Modules\Expense\Services\ExpensePermissions;

class ExpenseCategoryController extends Controller
{
    private function findOwn(int $id): ExpenseCategory
    {
        return ExpenseCategory::query()->where('company_id', auth()->user()->company_id)->findOrFail($id);
    }

    private function limits(SaveExpenseCategoryRequest $request): array
    {
        $number = fn ($key) => $request->filled($key) ? round((float) $request->input($key), 2) : null;

        return ['max_per_claim' => $number('max_per_claim'), 'monthly_limit' => $number('monthly_limit')];
    }

    private function row(ExpenseCategory $c, ?int $claims = null): array
    {
        return [
            'id' => $c->id,
            'name' => $c->name,
            'max_per_claim' => $c->max_per_claim,
            'monthly_limit' => $c->monthly_limit,
            'claims_count' => $claims ?? $c->claims_count ?? 0,
        ];
    }

    /** What the logged-in user may do here: the screens hide buttons that would only give a 403. */
    public function permissions()
    {
        return apiResponse(data: ExpensePermissions::all(auth()->user()));
    }

    /** Any logged-in user (the claim form needs it, including the limits to show as a hint). */
    public function index()
    {
        $categories = ExpenseCategory::query()
            ->where('company_id', auth()->user()->company_id)
            ->withCount('claims')
            ->orderBy('name')
            ->get();

        return apiResponse(data: $categories->map(fn ($c) => $this->row($c))->values());
    }

    public function store(SaveExpenseCategoryRequest $request)
    {
        $category = ExpenseCategory::create([
            'company_id' => auth()->user()->company_id,
            'name' => trim($request->input('name')),
        ] + $this->limits($request));

        return apiResponse(data: $this->row($category, 0), message: 'Category added successfully', statusCode: 201);
    }

    public function update(SaveExpenseCategoryRequest $request, int $id)
    {
        $category = $this->findOwn($id);
        $category->update(['name' => trim($request->input('name'))] + $this->limits($request));

        return apiResponse(data: $this->row($category->loadCount('claims')), message: 'Category updated successfully');
    }

    public function destroy(int $id)
    {
        $category = $this->findOwn($id);

        if ($category->claims()->exists()) {
            throw ValidationException::withMessages([
                'category' => ['This category is used by expense claims, so it cannot be deleted.'],
            ]);
        }

        $category->delete();

        return apiResponse(data: null, message: 'Category deleted successfully');
    }
}
