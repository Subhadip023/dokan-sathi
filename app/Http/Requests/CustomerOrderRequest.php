<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create / edit a customer booking. Unit and active-product checks happen in the controller. */
class CustomerOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $dokanId = $this->user()->currentDokan()?->id;

        return [
            // Scoped to the current shop: an id from another shop is rejected, not attached.
            'customer_id' => ['required', Rule::exists('coustomers', 'id')->where('dokan_id', $dokanId)],
            'order_date' => 'required|date',
            'delivery_date' => 'nullable|date|after_or_equal:order_date',
            'advance_paid' => 'nullable|numeric|min:0',
            'advance_paid_by' => \App\Support\PaidBy::RULE,
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:100',
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('dokan_id', $dokanId)],
            'items.*.qty' => 'required|numeric|min:0.001',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'Choose the customer this order is for.',
            'items.required' => 'Add at least one product.',
            'delivery_date.after_or_equal' => 'Delivery date can’t be before the order date.',
        ];
    }
}
