<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            // Scoped to the current shop so another shop's supplier/customer/product can't be attached.
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where('dokan_id', $this->user()->currentDokan()?->id)],
            'customer_id' => ['nullable', Rule::exists('coustomers', 'id')->where('dokan_id', $this->user()->currentDokan()?->id)],
            'order_date' => 'required|date',
            'status' => 'required|in:pending,ordered,received,cancelled',
            'notes' => 'nullable|string|max:1000',
            'paid_by' => \App\Support\PaidBy::RULE,
            'paid_on' => 'nullable|required_with:paid_by|date_format:Y-m-d',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['nullable', Rule::exists('products', 'id')->where('dokan_id', $this->user()->currentDokan()?->id)],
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
