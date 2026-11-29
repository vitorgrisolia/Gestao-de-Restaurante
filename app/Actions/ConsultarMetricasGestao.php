<?php

namespace App\Actions;

use App\Models\Ingrediente;
use App\Models\Pagamento;
use App\Models\PedidoItem;
use App\StatusItemPedido;
use App\StatusPedido;
use Carbon\CarbonImmutable;

class ConsultarMetricasGestao
{
    /** @return array<string, mixed> */
    public function handle(string $inicio, string $fim): array
    {
        $limites = [CarbonImmutable::parse($inicio)->startOfDay(), CarbonImmutable::parse($fim)->endOfDay()];
        $recebimentos = Pagamento::query()->whereNull('estornado_em')->whereBetween('pago_em', $limites)
            ->selectRaw('COALESCE(SUM(valor_centavos), 0) as total, COUNT(*) as pagamentos, COUNT(DISTINCT comanda_id) as comandas')
            ->toBase()->first();
        $total = (int) $recebimentos->total;
        $comandas = (int) $recebimentos->comandas;

        $itens = PedidoItem::query()
            ->whereNotIn('status', [StatusItemPedido::Rascunho, StatusItemPedido::Cancelado])
            ->whereHas('pedido', fn ($query) => $query->whereNotIn('status', [StatusPedido::Rascunho, StatusPedido::Cancelado]))
            ->whereBetween('enviado_em', $limites)
            ->select('item_cardapio_id', 'nome_item', 'tipo_venda')
            ->selectRaw('SUM(quantidade) as porcoes, SUM(quantidade * preco_unitario_centavos) as valor')
            ->groupBy('item_cardapio_id', 'nome_item', 'tipo_venda')
            ->orderByDesc('porcoes')->orderBy('item_cardapio_id')->orderBy('nome_item')->orderBy('tipo_venda')
            ->limit(5)->toBase()->get()
            ->map(fn ($item): array => [
                'nome' => $item->nome_item,
                'modalidade' => $item->tipo_venda,
                'porcoes' => (int) $item->porcoes,
                'valor_bruto' => $this->dinheiro((int) $item->valor),
            ])->all();

        $estoqueBaixo = Ingrediente::query()->where('ativo', true)->whereColumn('estoque_atual', '<=', 'estoque_minimo');
        $quantidadeEstoqueBaixo = $estoqueBaixo->count();
        $ingredientes = $estoqueBaixo->with('unidadeMedida:id,sigla')->orderBy('nome')->orderBy('id')->limit(10)->get()
            ->map(fn (Ingrediente $ingrediente): array => [
                'nome' => $ingrediente->nome,
                'saldo' => $ingrediente->estoque_atual,
                'minimo' => $ingrediente->estoque_minimo,
                'unidade' => $ingrediente->unidadeMedida->sigla,
            ])->all();

        return [
            'periodo' => ['inicio' => $inicio, 'fim' => $fim, 'fuso' => config('app.timezone')],
            'consultado_em' => now()->toIso8601String(),
            'recebimentos' => [
                'valor' => $this->dinheiro($total),
                'pagamentos' => (int) $recebimentos->pagamentos,
                'comandas' => $comandas,
                'media_por_comanda' => $comandas > 0 ? $this->dinheiro((int) round($total / $comandas)) : null,
            ],
            'itens_mais_pedidos' => $itens,
            'estoque' => ['no_minimo_ou_abaixo' => $quantidadeEstoqueBaixo, 'ingredientes' => $ingredientes],
            'fontes' => [
                'Recebimentos: pagamentos pela data pago_em, excluindo os atualmente estornados. Inclui pagamentos parciais; não representa lucro.',
                'Média recebida por comanda: recebimentos do período divididos pelas comandas distintas com esses pagamentos. Não é ticket de contas quitadas.',
                'Itens: até 5 grupos por produto, nome histórico e modalidade, ordenados por porções enviadas em enviado_em. Exclui rascunhos e cancelados. Valor bruto histórico sem taxas ou descontos; não é recebimento. Porções por peso não representam kg.',
                'Estoque: situação atual dos ingredientes ativos no mínimo ou abaixo, independente do período. Lista limitada a 10 ingredientes em ordem alfabética; o total inclui todos.',
            ],
        ];
    }

    private function dinheiro(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}
