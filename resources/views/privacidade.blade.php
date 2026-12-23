@extends('layouts.barbearia')

@section('title', 'Política de Privacidade')

@section('content')
<div class="wrap">
    <header class="page-head">
        <div>
            <h1>Política de Privacidade</h1>
            <p class="sub">Projeto académico da Universidade Fernando Pessoa</p>
        </div>
    </header>

    <h2>Dados recolhidos</h2>
    <p>Nome, email, telefone (se indicado), marcações, subscrições, pagamentos e avaliações.
    Se entrar com o Google, recebemos o seu nome, email e identificador da conta.</p>

    <h2>Google Calendar</h2>
    <p>Se um barbeiro ligar o Google Calendar, a aplicação usa esse acesso apenas para gerir os eventos
    das marcações. Os tokens ficam guardados para manter a ligação.</p>

    <h2>Utilização e partilha</h2>
    <p>Os dados servem apenas para o funcionamento da aplicação e não são vendidos.
    São usados serviços externos quando necessário: Google (login e calendário), Stripe (pagamentos)
    e o fornecedor de email.</p>

    <h2>Os seus direitos</h2>
    <p>Pode pedir o acesso, a correção ou a eliminação dos seus dados através de
    <a href="mailto:pedrojarodrigues06@gmail.com">pedrojarodrigues06@gmail.com</a>.</p>
</div>
@endsection
