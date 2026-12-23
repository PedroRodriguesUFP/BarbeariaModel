<?php

namespace App\Http\Requests;

use App\Models\Review;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validação (e autorização) das avaliações.
 *
 * Criar (POST): avalia-se uma marcação e dão-se duas notas, uma ao barbeiro
 * e outra ao serviço. Que a marcação é do cliente, está concluída e ainda
 * não foi avaliada verifica-se no controller (depende dos dados na base).
 *
 * Editar (PUT/PATCH): só mudam a nota e o comentário. O alvo nunca muda.
 */
class GuardarAvaliacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->isMethod('POST')) {
            return $this->user()->can('create', Review::class);
        }

        return $this->user()->can('update', $this->route('review'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->isMethod('POST')) {
            return [
                'appointment_id' => ['required', 'integer', 'exists:appointments,id'],
                'barber_rating' => ['required', 'integer', 'min:1', 'max:5'],
                'barber_comment' => ['nullable', 'string', 'max:1000'],
                'service_rating' => ['required', 'integer', 'min:1', 'max:5'],
                'service_comment' => ['nullable', 'string', 'max:1000'],
            ];
        }

        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'appointment_id.integer' => __('A marcação selecionada não é válida.'),
            'appointment_id.exists' => __('A marcação selecionada não existe.'),
            'barber_rating.integer' => __('A nota do barbeiro tem de ser um número inteiro.'),
            'barber_rating.min' => __('A nota do barbeiro tem de ser pelo menos 1.'),
            'barber_rating.max' => __('A nota do barbeiro não pode ultrapassar 5.'),
            'barber_comment.string' => __('O comentário ao barbeiro tem de ser texto.'),
            'barber_comment.max' => __('O comentário ao barbeiro não pode exceder 1000 caracteres.'),
            'service_rating.integer' => __('A nota do serviço tem de ser um número inteiro.'),
            'service_rating.min' => __('A nota do serviço tem de ser pelo menos 1.'),
            'service_rating.max' => __('A nota do serviço não pode ultrapassar 5.'),
            'service_comment.string' => __('O comentário ao serviço tem de ser texto.'),
            'service_comment.max' => __('O comentário ao serviço não pode exceder 1000 caracteres.'),
            'rating.integer' => __('A nota tem de ser um número inteiro.'),
            'rating.min' => __('A nota tem de ser pelo menos 1.'),
            'rating.max' => __('A nota não pode ultrapassar 5.'),
            'comment.string' => __('O comentário tem de ser texto.'),
            'comment.max' => __('O comentário não pode exceder 1000 caracteres.'),
            'appointment_id.required' => __('Escolha a marcação que quer avaliar.'),
            'barber_rating.required' => __('Dê uma nota de 1 a 5 ao barbeiro.'),
            'service_rating.required' => __('Dê uma nota de 1 a 5 ao serviço.'),
            'rating.required' => __('Dê uma nota de 1 a 5.'),
        ];
    }
}
