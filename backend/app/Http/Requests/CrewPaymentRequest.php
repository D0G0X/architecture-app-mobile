<?php

namespace App\Http\Requests;

use App\Support\Messages;
use Illuminate\Foundation\Http\FormRequest;

final class CrewPaymentRequest extends FormRequest
{
    public function rules(): array
    {
        $create = in_array($this->input('action'), ['prepare', 'pay'], true);

        return [
            'id' => 'required|uuid',
            'action' => 'required|string|in:prepare,pay,deliver,confirm',
            'date' => 'required|date_format:Y-m-d',
            'categoryId' => $create ? 'required|uuid' : 'missing',
            'rows' => 'required|array|list|min:1|max:100',
            'rows.*' => $create ? 'array:memberId,amount' : 'array:memberId,paymentId',
            'rows.*.memberId' => 'required|uuid|distinct:ignore_case',
            'rows.*.paymentId' => $create ? 'missing' : 'required|uuid|distinct:ignore_case',
            'rows.*.amount' => $create ? 'required|numeric|decimal:0,2|min:0.01|max:999999999999' : 'missing',
        ];
    }

    public function messages(): array
    {
        return [
            'rows.*.amount.*' => Messages::CREW_PAY_AMOUNT,
            'rows.*.memberId.*' => Messages::CREW_PAY_MEMBERS,
            'rows.*.paymentId.*' => Messages::CREW_PAY_UNAVAILABLE,
            'categoryId.*' => Messages::CREW_PAY_CATEGORY,
            'date.*' => Messages::CREW_PAY_DATE,
            '*' => Messages::CREW_PAY_INVALID,
        ];
    }
}
