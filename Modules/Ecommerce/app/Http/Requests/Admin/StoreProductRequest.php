<?php

namespace Modules\Ecommerce\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Strip payload keys for features that are disabled so stale client data
     * can never leak past validation into the service layer.
     */
    protected function prepareForValidation(): void
    {
        $drop = [];

        if (! ecommerce_feature('featured_image')) {
            $drop[] = 'featured_image';
        }
        if (! ecommerce_feature('gallery')) {
            $drop[] = 'gallery_images';
        }
        if (! ecommerce_feature('seo')) {
            $drop[] = 'seo';
        }
        if (! ecommerce_feature('attributes')) {
            $drop[] = 'attributes';
        }
        if (! ecommerce_feature('variable_products')) {
            $drop[] = 'variations';
        }
        if (! ecommerce_feature('tax')) {
            $drop[] = 'tax_status';
        }
        if (! ecommerce_feature('short_description')) {
            $drop[] = 'short_description';
        }
        if (! ecommerce_feature('virtual')) {
            $drop[] = 'virtual';
        }
        if (! ecommerce_feature('tags')) {
            $drop[] = 'tag_ids';
        }

        foreach ($drop as $key) {
            $this->request->remove($key);
        }
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:shop_items,slug'],
            'category_id' => ['nullable', 'integer', 'exists:shop_categories,id'],
            'type' => ['nullable', 'string', Rule::in(['simple', 'variable', 'downloadable'])],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in(['published', 'draft', 'inactive'])],
            'is_featured' => ['nullable', 'boolean'],
            'regular_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'lt:regular_price', 'max:99999999.99'],
            'sale_end_date' => ['nullable', 'date'],
            'points_price' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'sku' => ['nullable', 'string', 'max:100'],
            'manage_stock' => ['nullable', 'boolean'],
            'stock_quantity' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'stock_status' => ['nullable', 'string', Rule::in(['in_stock', 'out_of_stock', 'on_backorder'])],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'length' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'width' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'height' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'shipping_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'downloadable' => ['nullable', 'boolean'],
        ];

        if (ecommerce_feature('short_description')) {
            $rules['short_description'] = ['nullable', 'string'];
        }

        if (ecommerce_feature('featured_image')) {
            $rules['featured_image'] = ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'];
        }

        if (ecommerce_feature('gallery')) {
            $rules['gallery_images'] = ['nullable', 'array'];
            $rules['gallery_images.*'] = ['image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'];
        }

        if (ecommerce_feature('tax')) {
            $rules['tax_status'] = ['nullable', 'string', Rule::in(['taxable', 'shipping', 'none'])];
            $rules['tax_rate'] = ['nullable', 'numeric', 'min:0'];
        }

        if (ecommerce_feature('virtual')) {
            $rules['virtual'] = ['nullable', 'boolean'];
        }

        if (ecommerce_feature('tags')) {
            $rules['tag_ids'] = ['nullable', 'array'];
            $rules['tag_ids.*'] = ['integer', 'exists:shop_tags,id'];
        }

        if (ecommerce_feature('attributes')) {
            $rules['attributes'] = ['nullable', 'array'];
            $rules['attributes.*.name'] = ['required', 'string', 'max:100'];
            $rules['attributes.*.values'] = ['required'];
            $rules['attributes.*.used_for_variations'] = ['nullable', 'boolean'];
        }

        if (ecommerce_feature('variable_products')) {
            $rules['variations'] = ['nullable', 'array'];
            $rules['variations.*.sku'] = ['nullable', 'string', 'max:100'];
            $rules['variations.*.regular_price'] = ['nullable', 'numeric', 'min:0'];
            $rules['variations.*.sale_price'] = ['nullable', 'numeric', 'min:0'];
            $rules['variations.*.weight'] = ['nullable', 'numeric', 'min:0'];
            $rules['variations.*.length'] = ['nullable', 'numeric', 'min:0'];
            $rules['variations.*.width'] = ['nullable', 'numeric', 'min:0'];
            $rules['variations.*.height'] = ['nullable', 'numeric', 'min:0'];
            $rules['variations.*.manage_stock'] = ['nullable', 'boolean'];
            $rules['variations.*.stock_quantity'] = ['nullable', 'integer', 'min:0'];
            $rules['variations.*.stock_status'] = ['nullable', 'string'];
            $rules['variations.*.attribute_values'] = ['nullable'];
        }

        if (ecommerce_feature('seo')) {
            $rules['seo'] = ['nullable', 'array'];
            $rules['seo.focus_keyword'] = ['nullable', 'string', 'max:100'];
            $rules['seo.seo_title'] = ['nullable', 'string', 'max:255'];
            $rules['seo.meta_description'] = ['nullable', 'string', 'max:500'];
            $rules['seo.og_title'] = ['nullable', 'string', 'max:255'];
            $rules['seo.og_description'] = ['nullable', 'string', 'max:500'];
            $rules['seo.canonical_url'] = ['nullable', 'url', 'max:500'];
            $rules['seo.noindex'] = ['nullable', 'boolean'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'regular_price.max' => 'The regular price cannot exceed 99,999,999.99.',
            'sale_price.max' => 'The sale price cannot exceed 99,999,999.99.',
            'weight.max' => 'The weight cannot exceed 999,999.99 kg.',
            'length.max' => 'The length cannot exceed 999,999.99 cm.',
            'width.max' => 'The width cannot exceed 999,999.99 cm.',
            'height.max' => 'The height cannot exceed 999,999.99 cm.',
            'shipping_fee.max' => 'The shipping fee cannot exceed 99,999,999.99.',
            'stock_quantity.max' => 'The stock quantity is too large.',
            'points_price.max' => 'The points price is too large.',
        ];
    }
}
