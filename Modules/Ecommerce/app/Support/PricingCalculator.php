<?php

namespace Modules\Ecommerce\Support;

use App\Models\User;
use Modules\Ecommerce\Models\Cart;
use Modules\Ecommerce\Models\CartItem;

class PricingCalculator
{
    /**
     * Calculate the final price given regular and sale prices.
     */
    public static function calculateFinalPrice(?string $regularPrice, ?string $salePrice, ?string $saleEndDate = null): string
    {
        $regular = (float) ($regularPrice ?? 0);
        $sale = (float) ($salePrice ?? 0);

        if ($sale > 0 && $sale < $regular) {
            return number_format($sale, 2, '.', '');
        }

        return number_format($regular, 2, '.', '');
    }

    /**
     * Calculate the tax amount for an individual line item.
     */
    public static function calculateTaxAmount(string $finalPrice, ?string $taxRate, string $taxStatus = 'none', ?string $shippingFee = '0'): string
    {
        $rate = (float) ($taxRate ?? 0);

        if ($rate <= 0 || $taxStatus === 'none') {
            return '0.00';
        }

        $taxableAmount = 0;

        if ($taxStatus === 'taxable') {
            $taxableAmount = (float) $finalPrice;
        } elseif ($taxStatus === 'shipping') {
            $taxableAmount = (float) ($shippingFee ?? 0);
        }

        $taxAmount = $taxableAmount * ($rate / 100);

        return number_format($taxAmount, 2, '.', '');
    }

    /**
     * Calculate subtotal from cart items based on regular prices.
     *
     * @param  iterable<CartItem>  $items
     */
    public static function calculateSubtotal(iterable $items): string
    {
        $subtotal = 0.0;
        foreach ($items as $item) {
            $price = $item->variation
                ? (float) $item->variation->regular_price
                : (float) ($item->product?->regular_price ?? 0);
            $subtotal += ($price * $item->quantity);
        }

        return number_format($subtotal, 2, '.', '');
    }

    /**
     * Calculate discount amount from cart items based on sale prices.
     *
     * @param  iterable<CartItem>  $items
     */
    public static function calculateDiscount(iterable $items): string
    {
        $discount = 0.0;
        foreach ($items as $item) {
            $regPrice = $item->variation
                ? (float) $item->variation->regular_price
                : (float) ($item->product?->regular_price ?? 0);
            $finalPrice = $item->variation
                ? (float) $item->variation->final_price
                : (float) ($item->product?->final_price ?? 0);

            if ($regPrice > $finalPrice) {
                $discount += (($regPrice - $finalPrice) * $item->quantity);
            }
        }

        return number_format($discount, 2, '.', '');
    }

    /**
     * Calculate total tax for cart items.
     *
     * @param  iterable<CartItem>  $items
     */
    public static function calculateTax(iterable $items): string
    {
        $totalTax = 0.0;
        if (ecommerce_feature('tax', true)) {
            foreach ($items as $item) {
                $product = $item->product;
                if (! $product) {
                    continue;
                }

                $taxRate = (float) ($product->tax_rate ?? 0);
                if ($taxRate <= 0 || $product->tax_status === 'none') {
                    continue;
                }

                if ($product->tax_status === 'taxable') {
                    $finalPrice = $item->variation
                        ? (float) $item->variation->final_price
                        : (float) $product->final_price;
                    $lineTotal = $finalPrice * $item->quantity;
                    $totalTax += ($lineTotal * ($taxRate / 100));
                } elseif ($product->tax_status === 'shipping') {
                    $shippingFee = (float) ($product->shipping_fee ?? 0);
                    $totalTax += (($shippingFee * $item->quantity) * ($taxRate / 100));
                }
            }
        }

        return number_format($totalTax, 2, '.', '');
    }

    /**
     * Calculate shipping fee for cart items including product fees and global delivery settings.
     *
     * @param  iterable<CartItem>  $items
     */
    public static function calculateShipping(iterable $items): string
    {
        $itemsCollection = collect($items);
        if ($itemsCollection->isEmpty()) {
            return '0.00';
        }

        $deliveryEnabled = (bool) config('ecommerce.delivery_enabled', true);
        $deliveryCharge = (float) config('ecommerce.delivery_charge', 0.00);
        $freeDeliveryThreshold = (float) config('ecommerce.free_delivery_threshold', 0.00);

        $netItemsTotal = 0.0;
        $productShippingFees = 0.0;

        foreach ($itemsCollection as $item) {
            $finalPrice = $item->variation
                ? (float) $item->variation->final_price
                : (float) ($item->product?->final_price ?? 0);
            $netItemsTotal += ($finalPrice * $item->quantity);

            if ($item->product && (float) $item->product->shipping_fee > 0) {
                $productShippingFees += ((float) $item->product->shipping_fee * $item->quantity);
            }
        }

        $shippingFee = $productShippingFees;

        if ($deliveryEnabled && $deliveryCharge > 0) {
            if ($freeDeliveryThreshold > 0 && $netItemsTotal >= $freeDeliveryThreshold) {
                // Free delivery threshold reached
            } else {
                $shippingFee += $deliveryCharge;
            }
        }

        return number_format($shippingFee, 2, '.', '');
    }

    /**
     * Calculate point discount amount based on user's available points and cart net total.
     *
     * @param  iterable<CartItem>  $items
     */
    public static function calculatePointDiscount(iterable $items, ?User $user = null): string
    {
        if (! $user) {
            return '0.00';
        }

        $redemptionEnabled = (bool) config('ecommerce.points_redemption_enabled', true);
        if (! $redemptionEnabled) {
            return '0.00';
        }

        $userPoints = (int) ($user->points_balance ?? $user->points ?? 0);
        $minPointsRedeem = (int) config('ecommerce.min_points_redeem', 1);
        $pointsPerDollar = (float) config('ecommerce.points_per_dollar', 10);

        if ($userPoints < $minPointsRedeem || $pointsPerDollar <= 0) {
            return '0.00';
        }

        // Net items subtotal after product discounts
        $subtotal = (float) self::calculateSubtotal($items);
        $discount = (float) self::calculateDiscount($items);
        $netSubtotal = max(0.0, $subtotal - $discount);

        if ($netSubtotal <= 0) {
            return '0.00';
        }

        $potentialDiscount = $userPoints / $pointsPerDollar;
        $appliedDiscount = min($netSubtotal, $potentialDiscount);

        return number_format($appliedDiscount, 2, '.', '');
    }

    /**
     * Calculate grand total from subtotal, discount, tax, shipping, and point discount.
     */
    public static function calculateGrandTotal(
        string|float $subtotal,
        string|float $discount,
        string|float $tax,
        string|float $shipping,
        string|float $pointDiscount = 0
    ): string {
        $grandTotal = max(0, (float) $subtotal - (float) $discount + (float) $tax + (float) $shipping - (float) $pointDiscount);

        return number_format($grandTotal, 2, '.', '');
    }

    /**
     * Calculate complete order info array for a cart.
     *
     * @return array<string, string>
     */
    public static function calculateOrderInfo(Cart $cart, ?User $user = null): array
    {
        $user = $user ?? $cart->user ?? auth()->user();
        $subtotal = self::calculateSubtotal($cart->items);
        $discount = self::calculateDiscount($cart->items);
        $tax = self::calculateTax($cart->items);
        $shipping = self::calculateShipping($cart->items);
        $pointDiscount = self::calculatePointDiscount($cart->items, $user);
        $grandTotal = self::calculateGrandTotal($subtotal, $discount, $tax, $shipping, $pointDiscount);

        return [
            'sub_total_amount' => $subtotal,
            'discount_amount' => $discount,
            'total_tax_amount' => $tax,
            'total_point_discount_amount' => $pointDiscount,
            'total_shipping_fee_amount' => $shipping,
            'grand_total_amount' => $grandTotal,
        ];
    }

    /**
     * Calculate tax amount for a single cart item.
     */
    public static function calculateItemTax(CartItem $cartItem): string
    {
        $product = $cartItem->product;
        if (! $product || ! ecommerce_feature('tax', true)) {
            return '0.00';
        }

        $taxRate = (float) ($product->tax_rate ?? 0);
        if ($taxRate <= 0 || $product->tax_status === 'none') {
            return '0.00';
        }

        $taxAmount = 0.0;
        if ($product->tax_status === 'taxable') {
            $finalPrice = $cartItem->variation
                ? (float) $cartItem->variation->final_price
                : (float) $product->final_price;
            $lineTotal = $finalPrice * $cartItem->quantity;
            $taxAmount = $lineTotal * ($taxRate / 100);
        } elseif ($product->tax_status === 'shipping') {
            $shippingFee = (float) ($product->shipping_fee ?? 0);
            $taxAmount = ($shippingFee * $cartItem->quantity) * ($taxRate / 100);
        }

        return number_format($taxAmount, 2, '.', '');
    }

    /**
     * Calculate shipping fee for a single cart item.
     */
    public static function calculateItemShipping(CartItem $cartItem): string
    {
        $product = $cartItem->product;
        if (! $product) {
            return '0.00';
        }

        $fee = (float) ($product->shipping_fee ?? 0) * $cartItem->quantity;

        return number_format($fee, 2, '.', '');
    }
}
