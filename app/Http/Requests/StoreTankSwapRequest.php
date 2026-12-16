<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class StoreTankSwapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'incoming_product_id' => ['required', 'integer', 'exists:products,id'],
            'incoming_condition'  => ['required', 'string', 'in:filled,empty_shell'],
            'outgoing_product_id' => ['required', 'integer', 'exists:products,id'],
            'outgoing_condition'  => ['required', 'string', 'in:filled,empty_shell'],
            'quantity'            => ['required', 'integer', 'min:1', 'max:500'],
            'swap_date'           => ['nullable', 'date', 'before_or_equal:today'],
            'customer_id'         => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name'       => ['nullable', 'string', 'max:150'],
            'notes'               => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $inId = $this->input('incoming_product_id');
            $outId = $this->input('outgoing_product_id');
            $inCond = (string) $this->input('incoming_condition');
            $outCond = (string) $this->input('outgoing_condition');

            $incoming = $inId ? Product::find($inId) : null;
            $outgoing = $outId ? Product::find($outId) : null;

            if ($incoming && $incoming->isAccessory()) {
                $validator->errors()->add('incoming_product_id', 'Only LPG cylinder tanks can be swapped.');
            }

            if ($outgoing && $outgoing->isAccessory()) {
                $validator->errors()->add('outgoing_product_id', 'Only LPG cylinder tanks can be swapped.');
            }

            if ($inId && $outId && (int) $inId === (int) $outId && $inCond === $outCond) {
                $validator->errors()->add(
                    'outgoing_product_id',
                    'Cannot swap a tank into the exact same tank and stock condition.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'swap_date.before_or_equal' => 'Swap Date cannot be in the future.',
        ];
    }
}
