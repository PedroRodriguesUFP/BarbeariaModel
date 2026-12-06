<?php

namespace App\Http\Requests;

use App\Enums\Category;
use App\Models\Service;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validação de criar e editar serviços. Quem pode gerir serviços: ServicePolicy.
 */
class GuardarServicoRequest extends FormRequest
{
    // Criar (sem serviço na rota) ou editar (com serviço): a ServicePolicy decide.
    public function authorize(): bool
    {
        $service = $this->route('service');

        return $service
            ? $this->user()->can('update', $service)
            : $this->user()->can('create', Service::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'duration_minutes' => ['required', 'integer', 'min:1'],
            'category' => ['required', Rule::enum(Category::class)],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Indique o nome do serviço.',
            'name.string' => 'O nome do serviço tem de ser texto.',
            'name.max' => 'O nome do serviço não pode exceder 255 caracteres.',
            'description.string' => 'A descrição tem de ser texto.',
            'price.required' => 'Indique o preço.',
            'price.numeric' => 'O preço tem de ser um número válido.',
            'price.min' => 'O preço não pode ser negativo.',
            'duration_minutes.required' => 'Indique a duração em minutos.',
            'duration_minutes.integer' => 'A duração tem de ser um número inteiro de minutos.',
            'duration_minutes.min' => 'A duração tem de ser de pelo menos 1 minuto.',
            'category.required' => 'Escolha a categoria.',
            'category.enum' => 'A categoria selecionada não é válida.',
        ];
    }
}
