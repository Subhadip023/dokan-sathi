<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Rules\QuantityForUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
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

    protected function prepareForValidation(): void
    {
        if (! $this->filled('unit')) {
            $this->merge(['unit' => Product::UNIT_PIECES]);
        }

        // Loose goods have no packets: one stock unit is one kg/litre/...
        if (Product::unitIsLoose($this->input('unit'))) {
            $this->merge(['packet_size' => 1]);
        }
    }

    public function rules(): array
    {
        $currentDokanId = $this->user()->currentDokan()?->id;

        return [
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
            // "Add another size": the product this size was copied from joins the family too.
            'source_product_id' => 'nullable|integer',
            'source_variant_label' => 'nullable|string|max:50',
            'images' => 'nullable|array|max:' . \App\Models\ProductImage::MAX_PER_PRODUCT,
            'images.*' => 'image|mimes:jpeg,jpg,png,webp|max:5120',
            'dokan_id' => [
                'required',
                Rule::exists('dokans', 'id')->where(function ($query) use ($currentDokanId) {
                    return $query->where('id', $currentDokanId);
                }),
            ],
        ];
    }
}
