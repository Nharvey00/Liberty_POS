<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Customer;
use App\Models\Product;

class PosDiscountCalculator
{
    /**
     * Authoritative per-line discount calculation shared between validation and checkout persistence.
     *
     * @param  array{enabled: bool, mode: string, value: float}|null  $walkinPromoConfig
     * @return array{discount_amount: float, discount_label: ?string, discount_type: ?string, eligible: bool}
     */
    public static function calculateLine(
        Product $product,
        int $qty,
        float $lineGrossSubtotal,
        ?Customer $customer,
        ?string $requestedWalkinType,
        ?float $requestedWalkinRate,
        bool $isCashier,
        ?array $walkinPromoConfig = null
    ): array {
        if (!$product->isDiscountEligible() || $lineGrossSubtotal <= 0 || $qty <= 0) {
            return [
                'discount_amount' => 0.00,
                'discount_label'  => null,
                'discount_type'   => null,
                'eligible'        => false,
            ];
        }

        // Registered Customer: strictly database-authoritative (never trust client discount inputs)
        if ($customer !== null) {
            return self::calculateRegisteredCustomerLine($product, $qty, $lineGrossSubtotal, $customer);
        }

        // Walk-in Customer: restricted strictly to none, senior, pwd, or Admin-enabled promo
        return self::calculateWalkinLine(
            $qty,
            $lineGrossSubtotal,
            $requestedWalkinType,
            $requestedWalkinRate,
            $isCashier,
            $walkinPromoConfig ?? AppSetting::walkinPromoConfig()
        );
    }

    /**
     * Determine whether any Gasul-eligible product in the cart resolves to Senior or PWD for a registered customer.
     *
     * @param  iterable<int, Product>  $products
     */
    public static function customerRequiresSeniorPwdDetails(?Customer $customer, iterable $products): bool
    {
        if ($customer === null) {
            return false;
        }

        $customer->loadMissing('productDiscounts');
        $fallbackType = self::normalizeType($customer->default_discount_type);

        foreach ($products as $product) {
            if (!$product instanceof Product || !$product->isDiscountEligible()) {
                continue;
            }

            $rule = $customer->productDiscounts->firstWhere('product_id', $product->id);
            $effectiveType = $rule
                ? (self::normalizeType($rule->discount_type) ?: ($fallbackType ?: 'regular'))
                : $fallbackType;

            if (in_array($effectiveType, ['senior', 'pwd'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{discount_amount: float, discount_label: ?string, discount_type: ?string, eligible: bool}
     */
    private static function calculateRegisteredCustomerLine(
        Product $product,
        int $qty,
        float $lineGrossSubtotal,
        Customer $customer
    ): array {
        $customer->loadMissing('productDiscounts');
        $fallbackType = self::normalizeType($customer->default_discount_type);
        $rule = $customer->productDiscounts->firstWhere('product_id', $product->id);

        if ($rule !== null) {
            $value = max(0.0, (float) $rule->discount_value);
            $type = self::normalizeType($rule->discount_type) ?: ($fallbackType ?: 'regular');

            if ($value <= 0) {
                return [
                    'discount_amount' => 0.00,
                    'discount_label'  => null,
                    'discount_type'   => null,
                    'eligible'        => true,
                ];
            }

            if (strtolower((string) $rule->discount_mode) === 'percentage') {
                $rate = min(100.0, $value);
                $raw = round($lineGrossSubtotal * ($rate / 100), 2);
                $label = self::typeDisplayName($type) . ' (' . self::formatNumber($rate) . '%)';
            } else {
                $raw = round($value * $qty, 2);
                $label = self::typeDisplayName($type) . ' (₱' . number_format($value, 2) . '/unit)';
            }

            return [
                'discount_amount' => min($raw, $lineGrossSubtotal),
                'discount_label'  => substr($label, 0, 100),
                'discount_type'   => $type,
                'eligible'        => true,
            ];
        }

        if ($fallbackType !== null) {
            $defaultVal = max(0.0, (float) ($customer->default_discount_percentage ?? 0));

            if (in_array($fallbackType, ['senior', 'pwd'], true)) {
                $rate = $defaultVal > 0 ? min(100.0, $defaultVal) : 20.0;
                $raw = round($lineGrossSubtotal * ($rate / 100), 2);
                $label = self::typeDisplayName($fallbackType) . ' (' . self::formatNumber($rate) . '%)';
            } else {
                if ($defaultVal <= 0) {
                    return [
                        'discount_amount' => 0.00,
                        'discount_label'  => null,
                        'discount_type'   => null,
                        'eligible'        => true,
                    ];
                }
                $raw = round($defaultVal * $qty, 2);
                $label = self::typeDisplayName($fallbackType) . ' (₱' . number_format($defaultVal, 2) . '/unit)';
            }

            return [
                'discount_amount' => min($raw, $lineGrossSubtotal),
                'discount_label'  => substr($label, 0, 100),
                'discount_type'   => $fallbackType,
                'eligible'        => true,
            ];
        }

        return [
            'discount_amount' => 0.00,
            'discount_label'  => null,
            'discount_type'   => null,
            'eligible'        => true,
        ];
    }

    /**
     * @param  array{enabled: bool, mode: string, value: float}  $promoConfig
     * @return array{discount_amount: float, discount_label: ?string, discount_type: ?string, eligible: bool}
     */
    private static function calculateWalkinLine(
        int $qty,
        float $lineGrossSubtotal,
        ?string $requestedWalkinType,
        ?float $requestedWalkinRate,
        bool $isCashier,
        array $promoConfig
    ): array {
        $type = self::normalizeType($requestedWalkinType);

        if (in_array($type, ['senior', 'pwd'], true)) {
            $rate = ($isCashier || $requestedWalkinRate === null)
                ? 20.0
                : max(0.0, min(100.0, $requestedWalkinRate));
            $raw = round($lineGrossSubtotal * ($rate / 100), 2);
            $label = self::typeDisplayName($type) . ' (' . self::formatNumber($rate) . '%)';

            return [
                'discount_amount' => min($raw, $lineGrossSubtotal),
                'discount_label'  => substr($label, 0, 100),
                'discount_type'   => $type,
                'eligible'        => true,
            ];
        }

        if ($type === 'promo' && $promoConfig['enabled'] && $promoConfig['value'] > 0) {
            if ($promoConfig['mode'] === 'percentage') {
                $rate = min(100.0, (float) $promoConfig['value']);
                $raw = round($lineGrossSubtotal * ($rate / 100), 2);
                $label = 'Walk-In Promo (' . self::formatNumber($rate) . '%)';
            } else {
                $unitVal = (float) $promoConfig['value'];
                $raw = round($unitVal * $qty, 2);
                $label = 'Walk-In Promo (₱' . number_format($unitVal, 2) . '/unit)';
            }

            return [
                'discount_amount' => min($raw, $lineGrossSubtotal),
                'discount_label'  => substr($label, 0, 100),
                'discount_type'   => 'promo',
                'eligible'        => true,
            ];
        }

        return [
            'discount_amount' => 0.00,
            'discount_label'  => null,
            'discount_type'   => null,
            'eligible'        => true,
        ];
    }

    public static function normalizeType(?string $type): ?string
    {
        if ($type === null) {
            return null;
        }

        $normalized = strtolower(trim($type));
        if ($normalized === '' || $normalized === 'none') {
            return null;
        }

        return $normalized === 'custom' ? 'promo' : $normalized;
    }

    private static function typeDisplayName(string $type): string
    {
        return match ($type) {
            'senior' => 'Senior Citizen',
            'pwd'    => 'PWD',
            default  => ucfirst($type),
        };
    }

    private static function formatNumber(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        return rtrim(rtrim($formatted, '0'), '.');
    }
}
