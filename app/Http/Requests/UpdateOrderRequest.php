<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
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
    public function rules(): array
    {
        return [
            'supplier_id' => 'nullable|exists:suppliers,id',
            'customer_id' => 'nullable|exists:coustomers,id',
            'order_date' => 'required|date',
            'status' => 'required|in:pending,ordered,received,cancelled',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.product_name' => 'required|string|max:255',
            // Whole-number vs decimal is checked per product unit in OrderController.
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit_cost' => 'required|numeric|min:0',
            'items.*.selling_rate' => 'nullable|numeric|min:0',
            'items.*.packet_size' => 'nullable|integer|min:1',
            'items.*.description' => 'nullable|string|max:500',
        ];
    }
}
