<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateWorkingHoursRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isBarber() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'days' => ['sometimes', 'array:0,1,2,3,4,5,6'],
            'days.*' => ['array:active,start_time,end_time'],
            'days.*.active' => ['nullable', 'boolean'],
            'days.*.start_time' => ['nullable', 'date_format:H:i'],
            'days.*.end_time' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $days = $this->input('days', []);

            if (! is_array($days)) {
                return;
            }

            foreach ($days as $dayOfWeek => $dayData) {
                if (! is_array($dayData) || ! in_array($dayData['active'] ?? null, [true, 1, '1'], true)) {
                    continue;
                }

                $startTime = $dayData['start_time'] ?? null;
                $endTime = $dayData['end_time'] ?? null;

                if (! is_string($startTime) || $startTime === '') {
                    $validator->errors()->add("days.$dayOfWeek.start_time", __('Indica a hora de início para um dia ativo.'));
                }

                if (! is_string($endTime) || $endTime === '') {
                    $validator->errors()->add("days.$dayOfWeek.end_time", __('Indica a hora de fim para um dia ativo.'));
                }

                if (is_string($startTime) && is_string($endTime)
                    && preg_match('/^\d{2}:\d{2}$/', $startTime)
                    && preg_match('/^\d{2}:\d{2}$/', $endTime)
                    && $endTime <= $startTime) {
                    $validator->errors()->add("days.$dayOfWeek.end_time", __('A hora de fim tem de ser posterior à hora de início.'));
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'days.array' => __('Os horários enviados não são válidos.'),
            'days.*.array' => __('Os dados do dia não são válidos.'),
            'days.*.active.boolean' => __('O estado do dia não é válido.'),
            'days.*.start_time.date_format' => __('A hora de início tem de estar no formato HH:MM.'),
            'days.*.end_time.date_format' => __('A hora de fim tem de estar no formato HH:MM.'),
        ];
    }
}
