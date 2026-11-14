<?php

namespace App\Http\Controllers;

use App\Actions\RegistrarPagamento;
use App\FormaPagamento;
use App\Http\Requests\StorePagamentoRequest;
use App\Models\Comanda;
use Illuminate\Http\RedirectResponse;

class PagamentoController extends Controller
{
    public function store(StorePagamentoRequest $request, Comanda $comanda, RegistrarPagamento $registrar): RedirectResponse
    {
        $pagamento = $registrar->handle(
            $comanda,
            $request->user(),
            FormaPagamento::from((string) $request->validated('forma_pagamento')),
            (string) $request->validated('tipo_divisao'),
            $request->valorCentavos(),
            $request->itens(),
            $request->valorRecebidoCentavos(),
        );

        $comandaAberta = $pagamento->comanda->refresh()->ativa;
        $mensagem = $comandaAberta
            ? 'Pagamento parcial registrado.'
            : 'Pagamento registrado, comanda fechada e mesa liberada.';

        if ($pagamento->troco_centavos > 0) {
            $mensagem .= ' Troco: R$ '.number_format($pagamento->troco_centavos / 100, 2, ',', '.').'.';
        }

        return $comandaAberta ? back()->with('success', $mensagem) : redirect()->route('salao.index')->with('success', $mensagem);
    }
}
