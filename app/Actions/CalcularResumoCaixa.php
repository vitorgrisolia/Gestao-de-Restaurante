<?php

namespace App\Actions;

use App\FormaPagamento;
use App\Models\Caixa;
use App\Models\MovimentoCaixa;

class CalcularResumoCaixa
{
    /** @return array{saldo_dinheiro_centavos: int, liquido_por_forma: array<string, int>} */
    public function handle(Caixa $caixa): array
    {
        $totais = MovimentoCaixa::query()
            ->join('pagamentos', 'pagamentos.id', '=', 'movimentos_caixa.pagamento_id')
            ->where('movimentos_caixa.caixa_id', $caixa->id)
            ->whereIn('movimentos_caixa.tipo', ['entrada', 'estorno'])
            ->selectRaw('pagamentos.forma, SUM(movimentos_caixa.valor_centavos) as total')
            ->groupBy('pagamentos.forma')
            ->toBase()
            ->pluck('total', 'forma');

        $liquidoPorForma = [];
        foreach (FormaPagamento::cases() as $forma) {
            $liquidoPorForma[$forma->value] = (int) $totais->get($forma->value, 0);
        }

        return [
            'saldo_dinheiro_centavos' => $caixa->valor_abertura_centavos + $liquidoPorForma[FormaPagamento::Dinheiro->value],
            'liquido_por_forma' => $liquidoPorForma,
        ];
    }
}
