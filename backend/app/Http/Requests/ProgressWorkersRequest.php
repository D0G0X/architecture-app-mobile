<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ProgressWorkersRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $workers = $this->input('workers');
        if (is_string($workers)) {
            $this->merge(['workers' => json_decode($workers, true)]);
        }
    }

    public function rules(): array
    {
        // Older APKs and queued reports can still omit this field.
        return [
            'workers' => ['sometimes', 'array', 'list', 'min:1'],
            'workers.*' => ['array:memberId,taskId,quantity,fullName'],
            'workers.*.memberId' => ['required', 'uuid', 'distinct:ignore_case'],
            'workers.*.quantity' => ['required', 'numeric', 'decimal:0,4', 'gt:0', 'max:9999999999.9999'],
            'workers.*.taskId' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'workers.*.memberId.*' => 'Selecciona cada trabajador una sola vez.',
            'workers.*.taskId.*' => 'Selecciona una tarea válida.',
            'workers.*.quantity.*' => 'Indica el aporte de cada trabajador con hasta cuatro decimales y mayor que cero.',
            'workers.*' => 'Selecciona al menos un trabajador y revisa el reparto de cantidades.',
        ];
    }
}
