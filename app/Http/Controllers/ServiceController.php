<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\GuardarServicoRequest;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ServiceController extends Controller
{
    // Lista todos os serviços.
    public function index(Request $request)
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'barbeiro' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('role', UserRole::Barber->value),
            ],
            'ordem' => ['nullable', 'in:nome,preco'],
        ]);

        $ordem = $request->string('ordem')->toString();
        $ordem = in_array($ordem, ['nome', 'preco'], true) ? $ordem : 'nome';

        $services = Service::query()
            ->when(
                $request->filled('q'),
                fn ($query) => $query->whereLike('name', '%'.$request->string('q')->toString().'%')
            )
            ->when(
                $request->filled('barbeiro'),
                fn ($query) => $query->whereHas(
                    'barbers',
                    fn ($barbers) => $barbers->whereKey($request->integer('barbeiro'))
                )
            )
            ->orderBy($ordem === 'preco' ? 'price' : 'name')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $barbers = User::query()
            ->where('role', UserRole::Barber->value)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('services.index', compact('services', 'barbers', 'ordem'));
    }

    // Apresenta o formulário de criação.
    public function create()
    {
        $this->authorize('create', Service::class);

        return view('services.create');
    }

    // Valida e guarda um novo serviço.
    // Validação e autorização (ServicePolicy): GuardarServicoRequest.
    public function store(GuardarServicoRequest $request)
    {
        $validated = $request->validated();

        Service::create($validated);

        return redirect()
            ->route('services.index')
            ->with('success', __('Service created successfully.'));
    }

    // Apresenta um serviço específico.
    public function show(Service $service)
    {
        return view('services.show', compact('service'));
    }

    // Apresenta o formulário de edição.
    public function edit(Service $service)
    {
        $this->authorize('update', $service);

        return view('services.edit', compact('service'));
    }

    // Valida e atualiza um serviço.
    public function update(GuardarServicoRequest $request, Service $service)
    {
        $validated = $request->validated();

        $service->update($validated);

        return redirect()
            ->route('services.index')
            ->with('success', __('Service updated successfully.'));
    }

    // Apaga um serviço.
    public function destroy(Service $service)
    {
        $this->authorize('delete', $service);

        $service->delete();

        return redirect()
            ->route('services.index')
            ->with('success', __('Service deleted successfully.'));
    }
}
