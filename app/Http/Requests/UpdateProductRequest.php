<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Rules\QuantityForUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function messages(): array
    {
        return [
            'images.max' => 'A product can have at most ' . \App\Models\ProductImage::MAX_PER_PRODUCT . ' images.',
            'images.*.image' => 'Each file must be an image.',
            'images.*.mimes' => 'Images must be JPG, PNG or WebP.',
            'images.*.max' => 'Each image must be smaller than 5 MB.',
        ];
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }

    protected function prepareForValidation(): void
    {
        // Older clients don't send a unit: keep whatever the product already has.
        if (! $this->filled('unit')) {
            $this->merge(['unit' => $this->product()?->unit ?? Product::UNIT_PIECES]);
        }

        if (Product::unitIsLoose($this->input('unit'))) {
            $this->merge(['packet_size' => 1]);
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $product = $this->product();
                $ownsProduct = $product && (int) $product->dokan_id === (int) $this->user()->currentDokan()?->id;
                if ($ownsProduct && $this->input('unit') !== $product->unit && $product->hasStockHistory()) {
                    // Changing pcs -> kg would silently reinterpret past sales, orders and adjustments.
                    $validator->errors()->add(
                        'unit',
                        'This product already has sales, orders or stock adjustments, so its unit can\'t be changed. Create a new product for the other unit.'
                    );
                }
            },
        ];
    }

    public function rules(): array
    {
        return [
            'id' => 'required|exists:products,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'reorder_level' => 'required|integer|min:0',
            'unit' => ['required', Rule::in(array_keys(Product::UNITS))],
            'purchased_packets' => ['required', 'numeric', 'min:0', new QuantityForUnit($this->input('unit'))],
            'packet_size' => 'required|integer|min:1',
            'cost_rate' => 'required|numeric|min:0',
            'selling_rate' => 'required|numeric|min:0',
            'family_name' => 'nullable|string|max:255',
            'variant_label' => 'nullable|string|max:50',
            'images' => 'nullable|array|max:' . \App\Models\ProductImage::MAX_PER_PRODUCT,
            'images.*' => 'image|mimes:jpeg,jpg,png,webp|max:5120',
            'remove_image_ids' => 'nullable|array',
            'remove_image_ids.*' => 'integer',
            'cover_image_id' => 'nullable|integer',
        ];
    }
}
