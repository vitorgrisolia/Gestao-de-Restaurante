<?php

namespace App\Actions;

use App\Models\Caixa;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FecharCaixa
{
    public function __construct(private readonly CalcularResumoCaixa $calcularResumo) {}

    public function handle(Caixa $caixa, User $usuario, int $informado): Caixa
    {
        return DB::transaction(function () use ($caixa, $usuario, $informado): Caixa {
            $caixaBloqueado = Caixa::query()->lockForUpdate()->findOrFail($caixa->id);

            if (! $caixaBloqueado->aberto) {
                throw ValidationException::withMessages(['caixa' => 'Este caixa já foi fechado.']);
            }

            $esperado = $this->calcularResumo->handle($caixaBloqueado)['saldo_dinheiro_centavos'];
            $caixaBloqueado->update([
                'fechado_por_id' => $usuario->id,
                'aberto' => false,
                'valor_esperado_centavos' => $esperado,
                'valor_informado_centavos' => $informado,
                'diferenca_centavos' => $informado - $esperado,
                'fechado_em' => now(),
            ]);

            return $caixaBloqueado;
        });
    }
}
