<?php

namespace App\Http\Requests;

use App\Enums\FreeSource;
use App\Enums\ProductType;
use App\Models\Report;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReportRequest extends FormRequest
{
    /** Authorize before validating so unauthorized users get 403, not validation details. */
    public function authorize(): bool
    {
        return $this->isMethod('post')
            ? $this->user()->can('create', Report::class)
            : $this->user()->can('update', $this->route('report'));
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'report_date' => [$creating ? 'required' : 'sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            // A report's branch is fixed once created.
            'branch_id' => $creating
                ? ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereNull('deleted_at')]
                : ['prohibited'],
            'note' => ['nullable', 'string', 'max:2000'],
            'sales_revenue' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'revenue_currency' => ['sometimes', 'required', Rule::in(['USD', 'KHR'])],
            'submit' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_type' => ['required', Rule::enum(ProductType::class)],
            // FREE rows must state where the free units came from; PURCHASED rows must not.
            'items.*.free_source' => [
                'nullable',
                'required_if:items.*.product_type,'.ProductType::Free->value,
                'prohibited_if:items.*.product_type,'.ProductType::Purchased->value,
                Rule::enum(FreeSource::class),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'items.*.purchase_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.remark' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.free_source.required_if' => 'Free products require a free source.',
            'items.*.free_source.prohibited_if' => 'Purchased products cannot have a free source.',
            'items.*.quantity.gt' => 'Quantity must be greater than zero.',
        ];
    }
}
