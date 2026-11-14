<?php

namespace App\Actions;

use App\EstadoMesa;
use App\FormaPagamento;
use App\Models\Caixa;
use App\Models\Comanda;
use App\Models\Mesa;
use App\Models\Pagamento;
use App\Models\PedidoItem;
use App\Models\User;
use App\StatusComanda;
use App\StatusItemPedido;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrarPagamento
{
    public function __construct(private CalcularContaComanda $calcularConta) {}

    /** @param list<int> $itens */
    public function handle(Comanda $comanda, User $usuario, FormaPagamento $forma, string $tipoDivisao, int $valorInformado, array $itens = [], ?int $valorRecebido = null): Pagamento
    {
        return DB::transaction(function () use ($comanda, $usuario, $forma, $tipoDivisao, $valorInformado, $itens, $valorRecebido): Pagamento {
            $conta = Comanda::query()->lockForUpdate()->findOrFail($comanda->id);

            if (! $conta->ativa || $conta->status !== StatusComanda::Aberta) {
                throw ValidationException::withMessages(['comanda' => 'Esta comanda já foi fechada ou cancelada.']);
            }

            $totais = $this->calcularConta->handle($conta);

            if ($totais['total'] <= 0) {
                throw ValidationException::withMessages(['comanda' => 'Adicione pelo menos um item antes de fechar a comanda.']);
            }

            $caixa = Caixa::query()->where('aberto', true)->lockForUpdate()->latest('id')->first();

            if (! $caixa instanceof Caixa) {
                throw ValidationException::withMessages(['caixa' => 'Abra o caixa antes de receber pagamentos.']);
            }

            $valorAplicado = $this->valorSolicitado($conta, $tipoDivisao, $valorInformado, $itens, $totais['saldo']);
            $recebido = $valorAplicado;

            if ($forma === FormaPagamento::Dinheiro) {
                $recebido = $valorRecebido ?? ($tipoDivisao === 'integral' && $valorInformado > 0 ? $valorInformado : $valorAplicado);

                if ($recebido < $valorAplicado) {
                    throw ValidationException::withMessages(['valor_recebido' => 'O dinheiro recebido não pode ser menor que o valor a pagar.']);
                }
            } elseif ($valorRecebido !== null) {
                throw ValidationException::withMessages(['valor_recebido' => 'Informe dinheiro recebido somente para pagamentos em dinheiro.']);
            }

            $pagamento = $conta->pagamentos()->create([
                'caixa_id' => $caixa->id,
                'recebido_por_id' => $usuario->id,
                'forma' => $forma,
                'valor_centavos' => $valorAplicado,
                'valor_recebido_centavos' => $recebido,
                'troco_centavos' => $recebido - $valorAplicado,
                'tipo_divisao' => $tipoDivisao,
                'referencia_divisao' => $tipoDivisao === 'itens' ? $itens : null,
                'pago_em' => now(),
            ]);

            $caixa->movimentos()->create([
                'usuario_id' => $usuario->id,
                'pagamento_id' => $pagamento->id,
                'tipo' => 'entrada',
                'valor_centavos' => $valorAplicado,
                'descricao' => 'Pagamento da comanda #'.$conta->id,
                'registrado_em' => now(),
            ]);

            if ($valorAplicado === $totais['saldo']) {
                $conta->update(['status' => StatusComanda::Fechada, 'ativa' => null, 'fechada_em' => now()]);
                Mesa::query()->whereKey($conta->mesa_id)->update(['estado' => EstadoMesa::Livre]);
            }

            return $pagamento;
        });
    }

    /** @param list<int> $itens */
    private function valorSolicitado(Comanda $comanda, string $tipo, int $valor, array $itens, int $saldo): int
    {
        $solicitado = match ($tipo) {
            'integral' => $saldo,
            'itens' => $this->valorDosItens($comanda, $itens),
            'pessoa', 'valor' => $valor,
            default => throw ValidationException::withMessages(['tipo_divisao' => 'Selecione uma divisão de pagamento válida.']),
        };

        if ($solicitado <= 0) {
            throw ValidationException::withMessages(['valor' => 'Informe um valor maior que zero.']);
        }

        if ($solicitado > $saldo) {
            throw ValidationException::withMessages([
                $tipo === 'itens' ? 'itens' : 'valor' => 'O valor selecionado excede o saldo da comanda. Use a divisão por valor para pagar somente o saldo restante.',
            ]);
        }

        return $solicitado;
    }

    /** @param list<int> $ids */
    private function valorDosItens(Comanda $comanda, array $ids): int
    {
        $itens = PedidoItem::query()
            ->whereIn('id', $ids)
            ->whereHas('pedido', fn ($query) => $query->where('comanda_id', $comanda->id))
            ->where('status', '!=', StatusItemPedido::Cancelado)
            ->get();

        if ($ids === [] || $itens->count() !== count($ids)) {
            throw ValidationException::withMessages(['itens' => 'Selecione somente itens não cancelados desta comanda.']);
        }

        $idsPagos = $comanda->pagamentos()
            ->whereNull('estornado_em')
            ->where('tipo_divisao', 'itens')
            ->get(['referencia_divisao'])
            ->flatMap(fn (Pagamento $pagamento): array => $pagamento->referencia_divisao ?? []);

        if ($idsPagos->intersect($ids)->isNotEmpty()) {
            throw ValidationException::withMessages(['itens' => 'Um ou mais itens selecionados já foram pagos.']);
        }

        return (int) $itens->sum(fn (PedidoItem $item): int => $item->subtotalCentavos());
    }
}
