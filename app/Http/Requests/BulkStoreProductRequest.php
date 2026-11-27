<?php

namespace App\Http\Requests;

use App\Models\ProductImage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create several sizes of one product family in a single request. */
class BulkStoreProductRequest extends FormRequest
{
    public const MAX_SIZES = 30;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $currentDokanId = $this->user()->currentDokan()?->id;

        return [
            'dokan_id' => [
                'required',
                Rule::exists('dokans', 'id')->where(fn ($query) => $query->where('id', $currentDokanId)),
            ],
            'family_name' => 'required|string|max:200',
            'description' => 'nullable|string',
            'reorder_level' => 'required|integer|min:0',

            'sizes' => 'required|array|min:1|max:' . self::MAX_SIZES,
            'sizes.*.variant_label' => 'required|string|max:50|distinct:ignore_case',
            'sizes.*.packet_size' => 'required|integer|min:1',
            'sizes.*.cost_rate' => 'required|numeric|min:0',
            'sizes.*.selling_rate' => 'required|numeric|min:0',
            'sizes.*.purchased_packets' => 'required|integer|min:0',

            // Family photos: saved on the first size; the other sizes show them as fallback.
            'images' => 'nullable|array|max:' . ProductImage::MAX_PER_PRODUCT,
            'images.*' => 'image|mimes:jpeg,jpg,png,webp|max:5120',
        ];
    }

    public function messages(): array
    {
        return [
            'sizes.required' => 'Add at least one size.',
            'sizes.*.variant_label.required' => 'Enter the size.',
            'sizes.*.variant_label.distinct' => 'This size is listed twice.',
            'sizes.*.packet_size.required' => 'Required.',
            'sizes.*.cost_rate.required' => 'Required.',
            'sizes.*.selling_rate.required' => 'Required.',
            'sizes.*.purchased_packets.required' => 'Required.',
            'images.max' => 'At most ' . ProductImage::MAX_PER_PRODUCT . ' photos.',
            'images.*.image' => 'Each file must be an image.',
            'images.*.mimes' => 'Photos must be JPG, PNG or WebP.',
            'images.*.max' => 'Each photo must be smaller than 5 MB.',
        ];
    }
}
