<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validação (e autorização) de criar e editar marcações.
 *
 * Criar (POST): a policy decide quem pode marcar.
 * Editar (PUT/PATCH): a policy olha para a marcação concreta.
 * Se a policy disser que não, o pedido termina em 403 antes de chegar ao controller.
 */
class GuardarMarcacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->isMethod('POST')) {
            return $this->user()->can('create', Appointment::class);
        }

        return $this->user()->can('update', $this->route('appointment'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'date' => ['required', 'date', 'after_or_equal:today'],
            'time' => ['required', 'date_format:H:i'],

            // O utilizador escolhido tem mesmo de ser um barbeiro.
            'barber_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', UserRole::Barber->value),
            ],

            'service_id' => ['required', 'exists:services,id'],
        ];

        // Ao criar, o admin escolhe o cliente. O cliente marca sempre para si.
        if ($this->isMethod('POST') && $this->user()->isAdmin()) {
            $rules['customer_id'] = [
                'required',
                Rule::exists('users', 'id')->where('role', UserRole::Client->value),
            ];
        }

        // F5: marcação coberta pela subscrição (só ao criar).
        if ($this->isMethod('POST')) {
            $rules['use_subscription'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * Com "use_subscription", o cliente tem de ter uma subscrição ativa.
     * Quota, janela e período são validados pelo SubscriptionBookingService.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->isMethod('POST') || ! $this->boolean('use_subscription') || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $customer = $this->user()->isAdmin()
                    ? User::find($this->input('customer_id'))
                    : $this->user();

                if ($customer?->activeSubscription() === null) {
                    $validator->errors()->add('use_subscription', __('Não existe uma subscrição ativa para usar nesta marcação.'));
                }
            },

            // O "date => after_or_equal:today" sozinho deixa passar qualquer
            // hora de hoje, mesmo já passada. O picker de horários só pinta
            // isso a cinzento em JavaScript; o campo "time" continua editável
            // à mão, por isso o bloqueio tem de estar aqui também.
            function (Validator $validator) {
                $date = $this->input('date');
                $time = $this->input('time');

                if (! $date || ! $time || $validator->errors()->hasAny(['date', 'time'])) {
                    return;
                }

                if (Carbon::parse($date.' '.$time)->isPast()) {
                    $validator->errors()->add('time', __('Não é possível marcar para uma hora que já passou.'));
                }
            },
        ];
    }

    // O cliente com subscrição ativa a pedir para a usar.
    public function subscriptionCustomer(): ?User
    {
        if (! $this->boolean('use_subscription')) {
            return null;
        }

        return $this->user()->isAdmin()
            ? User::findOrFail($this->input('customer_id'))
            : $this->user();
    }

    public function messages(): array
    {
        return [
            'date.required' => __('Indique a data.'),
            'date.after_or_equal' => __('A data não pode ser anterior a hoje.'),
            'time.required' => __('Indique a hora.'),
            'time.date_format' => __('A hora tem de estar no formato HH:MM.'),
            'barber_id.required' => __('Escolha um barbeiro.'),
            'barber_id.exists' => __('O barbeiro escolhido não é válido.'),
            'service_id.required' => __('Escolha um serviço.'),
            'customer_id.required' => __('Escolha o cliente.'),
            'customer_id.exists' => __('O cliente escolhido não é válido.'),
            'use_subscription.boolean' => __('Indique se quer usar a subscrição.'),
        ];
    }
}
