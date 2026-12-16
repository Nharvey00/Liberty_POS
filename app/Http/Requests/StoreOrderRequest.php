<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\AppSetting;
use App\Models\Customer;
use App\Models\Product;
use App\Services\PosDiscountCalculator;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; 
    }

    public function rules(): array
    {
        return [
            'branch_id'         => 'nullable|exists:branches,id',
            // Strictly require customer ONLY if paying by Credit
            'customer_id'       => 'required_if:payment_method,Credit|nullable|exists:customers,id',
            'payment_method'    => 'required|in:Cash,Credit',
            'transaction_date'  => ['nullable', 'date', 'before_or_equal:today'],
            'discount_amount'   => 'nullable|numeric|min:0',
            'discount_rate'     => 'nullable|numeric|min:0|max:100',
            'discount_type'     => 'nullable|in:none,regular,tertiary,industrial,senior,pwd,promo,custom',
            'discount_reference_name' => 'nullable|string|max:255',
            'discount_reference_id'   => 'nullable|string|max:255',
            'senior_id'         => 'nullable|string|max:50', // kept for backwards compatibility if needed
            'items'             => 'required|array|min:1',
            'items.*.product_id'=> 'required|exists:products,id',
            'items.*.quantity'  => 'required|integer|min:1',
            'items.*.is_swap'   => 'required|boolean',
            'items.*.residual_kg'=> 'nullable|numeric|min:0',
        ];
    }

    /**
     * Configure the validator instance with cross-field and business rules.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $customerId = $this->input('customer_id');
            $customer = $customerId ? Customer::with('productDiscounts')->find($customerId) : null;
            $isCokeResidual = $customer && in_array($customer->customer_type, ['Coke (Residual)', 'Company', 'Corporate']);

            // Block new Credit (Utang) transactions for missing or inactive credit accounts
            if ($this->input('payment_method') === 'Credit' && $customer) {
                $creditAccount = $customer->creditAccount;
                if (!$creditAccount) {
                    $validator->errors()->add('customer_id', 'This customer does not have an approved credit account.');
                } elseif (!$creditAccount->is_active) {
                    $validator->errors()->add('customer_id', "This customer's credit account is inactive. Credit (Utang) transactions are not allowed.");
                }
            }

            $items = $this->input('items', []);

            if (!is_array($items)) {
                return;
            }

            $orderSubtotal = 0;
            $cumulativeQtyByProduct = [];
            $branchId = \App\Services\BranchContextService::operationalBranchId(
                $this->filled('branch_id') ? (int) $this->input('branch_id') : null
            );
            $cartProducts = [];

            foreach ($items as $index => $item) {
                if (!isset($item['product_id'])) {
                    continue;
                }

                $product = Product::find($item['product_id']);
                if (!$product) {
                    continue;
                }
                $cartProducts[] = $product;

                $availableStock = \Illuminate\Support\Facades\Schema::hasTable('branch_inventory')
                    ? (int) \App\Services\BranchInventoryService::getOrCreate($product, $branchId)->stock_quantity
                    : (int) $product->stock_quantity;

                $qty = (int)($item['quantity'] ?? 1);
                $cumulativeQtyByProduct[$product->id] = ($cumulativeQtyByProduct[$product->id] ?? 0) + $qty;
                if ($cumulativeQtyByProduct[$product->id] > $availableStock) {
                    $validator->errors()->add(
                        "items.{$index}.quantity",
                        "Insufficient stock for {$product->name}. Available: {$availableStock}."
                    );
                }

                $isSwap = filter_var($item['is_swap'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $residual = $item['residual_kg'] ?? null;
                $itemSubtotal = 0;

                // Coke (Residual) cylinder validation rules
                if ($isCokeResidual && !$product->isAccessory()) {
                    if ($isSwap) {
                        // Enforce quantity = 1 per swapped tank for individual residual tracking
                        if ($qty > 1) {
                            $validator->errors()->add(
                                "items.{$index}.quantity",
                                "For Coke (Residual) accounts, swapped tanks must be recorded with quantity = 1 per line item to accurately track individual residual weights."
                            );
                        }

                        // Residual KG is strictly required for Coke (Residual) swaps
                        if (is_null($residual) || $residual === '') {
                            $validator->errors()->add(
                                "items.{$index}.residual_kg",
                                "Residual KG is required for Coke (Residual) tank swaps."
                            );
                        } elseif (!is_numeric($residual) || $residual < 0) {
                            $validator->errors()->add(
                                "items.{$index}.residual_kg",
                                "Residual KG must be a valid number greater than or equal to 0."
                            );
                        } elseif ((float)$residual > (float)$product->standard_capacity_kg) {
                            $validator->errors()->add(
                                "items.{$index}.residual_kg",
                                "Residual KG ({$residual}kg) cannot exceed the cylinder standard capacity ({$product->standard_capacity_kg}kg)."
                            );
                        }

                        $actualConsumed = max(0, $product->standard_capacity_kg - (float)($residual ?? 0));
                        $pricePerKg = $product->price / $product->standard_capacity_kg;
                        $itemSubtotal = $actualConsumed * $pricePerKg * $qty;
                    } else {
                        // Buying a new cylinder without swap: NO residual required, flat new_cylinder_price applies
                        $unitPrice = !is_null($product->new_cylinder_price) ? $product->new_cylinder_price : $product->price;
                        $itemSubtotal = $unitPrice * $qty;
                    }
                } else {
                    // Normal customer or accessory
                    if (!$isSwap && !is_null($product->new_cylinder_price)) {
                        $itemSubtotal = $product->new_cylinder_price * $qty;
                    } else {
                        $itemSubtotal = $product->price * $qty;
                    }
                }

                $orderSubtotal += $itemSubtotal;
            }

            $discountType = $this->input('discount_type');
            $normalizedDiscountType = (!empty($discountType) && strtolower(trim((string) $discountType)) !== 'none')
                ? strtolower(trim((string) $discountType))
                : null;

            // Discount cannot exceed the order subtotal
            $discount = (float)$this->input('discount_amount', 0);
            if ($discount > 0 && $discount > $orderSubtotal) {
                $validator->errors()->add(
                    'discount_amount',
                    'Discount amount (₱' . number_format($discount, 2) . ') cannot exceed the order subtotal (₱' . number_format($orderSubtotal, 2) . ').'
                );
            }

            if (!$customer) {
                // Walk-in customers may ONLY use None, Senior Citizen, PWD, or Admin-active Promo
                if ($normalizedDiscountType !== null && !in_array($normalizedDiscountType, ['senior', 'pwd', 'promo'], true)) {
                    $validator->errors()->add(
                        'discount_type',
                        'Walk-in customers are only eligible for None, Senior Citizen, PWD, or active Promo discounts.'
                    );
                }

                if ($normalizedDiscountType === 'promo') {
                    $promoConfig = AppSetting::walkinPromoConfig();
                    if (!$promoConfig['enabled'] || $promoConfig['value'] <= 0) {
                        $validator->errors()->add(
                            'discount_type',
                            'Walk-in promo discount is currently disabled.'
                        );
                    }
                }

                if (in_array($normalizedDiscountType, ['senior', 'pwd'], true)) {
                    if (empty($this->input('discount_reference_name'))) {
                        $validator->errors()->add(
                            'discount_reference_name',
                            'Senior/PWD Name is required for this discount type.'
                        );
                    }
                    if (empty($this->input('discount_reference_id'))) {
                        $validator->errors()->add(
                            'discount_reference_id',
                            'ID Number is required for this discount type.'
                        );
                    }
                }
            } else {
                // Registered customer: check if any Gasul item in cart resolves to Senior/PWD
                if (PosDiscountCalculator::customerRequiresSeniorPwdDetails($customer, $cartProducts)) {
                    $effectiveRefName = trim((string) ($customer->default_discount_ref_name ?: $this->input('discount_reference_name', '')));
                    $effectiveRefId = trim((string) ($customer->default_discount_ref_id ?: ($this->input('discount_reference_id') ?: $this->input('senior_id', ''))));

                    if ($effectiveRefName === '') {
                        $validator->errors()->add(
                            'discount_reference_name',
                            'Senior/PWD Name is required for this discount type.'
                        );
                    }
                    if ($effectiveRefId === '') {
                        $validator->errors()->add(
                            'discount_reference_id',
                            'ID Number is required for this discount type.'
                        );
                    }
                }
            }
        });
    }
    
    public function messages(): array
    {
        return [
            'customer_id.required_if' => 'A registered customer must be selected to process a Credit (Utang) transaction.',
            'transaction_date.before_or_equal' => 'Date Bought cannot be in the future.',
            'items.required' => 'At least one item must be added to the cart.',
            'items.min' => 'At least one item must be added to the cart.',
            'items.*.quantity.required' => 'Item quantity is required.',
            'items.*.quantity.integer' => 'Item quantity must be a whole number.',
            'items.*.quantity.min' => 'Item quantity must be at least 1.',
        ];
    }
}