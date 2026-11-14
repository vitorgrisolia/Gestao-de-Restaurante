<?php

namespace App\Http\Requests;

use App\FormaPagamento;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePagamentoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['tipo_divisao' => $this->input('tipo_divisao', 'integral')]);
    }

    public function authorize(): bool
    {
        return $this->user()?->papel->podeReceberPagamento() ?? false;
    }

    /** @return array<string,ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'forma_pagamento' => ['required', Rule::enum(FormaPagamento::class)],
            'tipo_divisao' => ['required', Rule::in(['integral', 'pessoa', 'itens', 'valor'])],
            'valor' => ['required_if:tipo_divisao,valor,pessoa', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'valor_recebido' => ['nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99', 'prohibited_unless:forma_pagamento,dinheiro'],
            'itens' => ['required_if:tipo_divisao,itens', 'nullable', 'array', Rule::when($this->input('tipo_divisao') === 'itens', ['min:1'])],
            'itens.*' => ['required', 'integer', 'distinct', 'exists:pedido_itens,id'],
        ];
    }

    public function valorCentavos(): int
    {
        return (int) round($this->float('valor') * 100);
    }

    public function valorRecebidoCentavos(): ?int
    {
        $valor = $this->validated('valor_recebido');

        return $valor === null ? null : (int) round((float) $valor * 100);
    }

    /** @return list<int> */
    public function itens(): array
    {
        return array_values(array_map('intval', $this->validated('itens') ?? []));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'forma_pagamento.enum' => 'Selecione uma forma de pagamento válida.',
            'valor.required_if' => 'Informe o valor a pagar.',
            'valor.decimal' => 'Informe o valor a pagar com no máximo duas casas decimais.',
            'valor_recebido.decimal' => 'Informe o dinheiro recebido com no máximo duas casas decimais.',
            'valor_recebido.prohibited_unless' => 'Informe dinheiro recebido somente para pagamentos em dinheiro.',
            'itens.required_if' => 'Selecione pelo menos um item para pagar.',
            'itens.min' => 'Selecione pelo menos um item para pagar.',
        ];
    }
}
