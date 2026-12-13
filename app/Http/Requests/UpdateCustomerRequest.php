<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('product_discounts');
        if (is_array($rows)) {
            $filtered = array_values(array_filter($rows, function ($row) {
                if (!is_array($row)) {
                    return false;
                }
                $productId = $row['product_id'] ?? null;
                $discountValue = $row['discount_value'] ?? null;
                return ($productId !== null && $productId !== '') || ($discountValue !== null && $discountValue !== '');
            }));

            $this->merge(['product_discounts' => $filtered]);
        }
    }

    public function rules(): array
    {
        return [
            'first_name' => 'required|string|max:255',
            'middle_name' => 'nullable|string|max:255',
            'last_name' => 'required|string|max:255',
            'suffix' => 'nullable|string|max:50',
            'customer_type' => 'required|string|in:Tertiary,Household,Industrial,MRO,Service Station,Commercial,Main Store,Coke (Residual),Company,Corporate,Normal,Retail,Individual',
            'phone' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'business_name' => 'nullable|string|max:255',
            'tin_number' => 'nullable|string|max:255',
            'default_discount_type' => 'nullable|string|in:none,senior,pwd,regular,tertiary,industrial,promo',
            'default_discount_percentage' => 'nullable|numeric|min:0',
            'default_discount_ref_name' => 'nullable|string|max:255',
            'default_discount_ref_id' => 'nullable|string|max:255',
            'product_discounts' => ['nullable', 'array'],
            'product_discounts.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'product_discounts.*.discount_mode' => ['required', 'string', 'in:fixed,percentage'],
            'product_discounts.*.discount_value' => ['required', 'numeric', 'min:0'],
            'product_discounts.*.discount_type' => ['nullable', 'string', 'in:regular,tertiary,industrial,senior,pwd,promo'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $type = strtolower((string) $this->input('default_discount_type', ''));
            $value = $this->input('default_discount_percentage');

            if (in_array($type, ['senior', 'pwd'], true) && $value !== null && $value !== '' && (float) $value > 100) {
                $validator->errors()->add(
                    'default_discount_percentage',
                    'Percentage discount for Senior/PWD cannot exceed 100%.'
                );
            }

            $rows = $this->input('product_discounts', []);
            if (is_array($rows)) {
                foreach ($rows as $index => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $productId = $row['product_id'] ?? null;
                    if ($productId) {
                        $product = Product::find($productId);
                        if ($product && !$product->isDiscountEligible()) {
                            $validator->errors()->add(
                                "product_discounts.{$index}.product_id",
                                "Per-product discounts apply to Gasul LPG cylinders only ({$product->name} is not eligible)."
                            );
                        }
                    }

                    $mode = strtolower((string) ($row['discount_mode'] ?? 'fixed'));
                    $val = $row['discount_value'] ?? null;
                    if ($mode === 'percentage' && $val !== null && $val !== '' && (float) $val > 100) {
                        $validator->errors()->add(
                            "product_discounts.{$index}.discount_value",
                            'Percentage discount cannot exceed 100%.'
                        );
                    }
                }
            }
        });
    }
}