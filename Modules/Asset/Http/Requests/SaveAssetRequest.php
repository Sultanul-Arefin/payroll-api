<?php

namespace Modules\Asset\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Asset\Entities\Asset;
use Modules\Asset\Entities\AssetCategory;

class SaveAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'asset_tag' => ['required', 'string', 'max:60'],
            'category_id' => ['nullable', 'integer'],
            'serial_number' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d'],
            'purchase_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'warranty_expires_at' => ['nullable', 'date_format:Y-m-d'],
            'condition' => ['required', Rule::in(Asset::CONDITIONS)],
            // "assigned" is never set by hand; it comes from assigning the asset to someone.
            'status' => ['sometimes', Rule::in(Asset::MANUAL_STATUSES)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $companyId = $this->user()->company_id;
            $id = $this->route('id');

            $tagTaken = Asset::query()->forCompany($companyId)
                ->where('asset_tag', $this->input('asset_tag'))
                ->when($id, fn ($q) => $q->where('assets.id', '!=', $id))
                ->exists();
            if ($tagTaken) {
                $v->errors()->add('asset_tag', 'This asset tag is already in use.');
            }

            if ($this->filled('category_id')
                && ! AssetCategory::query()->where('company_id', $companyId)->whereKey($this->input('category_id'))->exists()) {
                $v->errors()->add('category_id', 'The selected category is invalid.');
            }

            $purchase = $this->input('purchase_date');
            $warranty = $this->input('warranty_expires_at');
            if ($purchase && $warranty && $warranty < $purchase) {
                $v->errors()->add('warranty_expires_at', 'Warranty cannot end before the purchase date.');
            }
        });
    }
}
