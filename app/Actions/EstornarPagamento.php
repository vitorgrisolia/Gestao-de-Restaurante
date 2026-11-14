<?php

namespace App\Actions;

use App\EstadoMesa;
use App\Models\Caixa;
use App\Models\Comanda;
use App\Models\Mesa;
use App\Models\Pagamento;
use App\Models\User;
use App\StatusComanda;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EstornarPagamento
{
    public function handle(Pagamento $pagamento, User $usuario, string $motivo): Pagamento
    {
        return DB::transaction(function () use ($pagamento, $usuario, $motivo): Pagamento {
            $comanda = Comanda::query()->lockForUpdate()->findOrFail($pagamento->comanda_id);
            $caixa = Caixa::query()->where('aberto', true)->latest('id')->lockForUpdate()->first();
            $pagamentoBloqueado = Pagamento::query()->lockForUpdate()->findOrFail($pagamento->id);

            if ($pagamentoBloqueado->estornado_em !== null) {
                throw ValidationException::withMessages(['pagamento' => 'Este pagamento já foi estornado.']);
            }

            if (! $caixa instanceof Caixa) {
                throw ValidationException::withMessages(['caixa' => 'Abra o caixa antes de registrar um estorno.']);
            }

            if ($comanda->status === StatusComanda::Fechada) {
                $mesa = Mesa::query()->lockForUpdate()->findOrFail($comanda->mesa_id);

                if (! $mesa->ativa || $mesa->estado !== EstadoMesa::Livre || $mesa->comandaAtiva()->exists()) {
                    throw ValidationException::withMessages([
                        'pagamento' => 'Não é possível reabrir esta comanda porque a mesa não está livre. Finalize o atendimento atual antes de estornar.',
                    ]);
                }

                $comanda->update(['status' => StatusComanda::Aberta, 'ativa' => true, 'fechada_em' => null]);
                $mesa->update(['estado' => EstadoMesa::Ocupada]);
            }

            $pagamentoBloqueado->update([
                'estornado_por_id' => $usuario->id,
                'motivo_estorno' => $motivo,
                'estornado_em' => now(),
            ]);

            $caixa->movimentos()->create([
                'usuario_id' => $usuario->id,
                'pagamento_id' => $pagamentoBloqueado->id,
                'tipo' => 'estorno',
                'valor_centavos' => -$pagamentoBloqueado->valor_centavos,
                'descricao' => 'Estorno: '.$motivo,
                'registrado_em' => now(),
            ]);

            return $pagamentoBloqueado;
        });
    }
}
