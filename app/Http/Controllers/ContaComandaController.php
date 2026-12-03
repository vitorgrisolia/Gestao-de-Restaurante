<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateContaComandaRequest;
use App\Models\Comanda;
use App\StatusComanda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContaComandaController extends Controller
{
    public function update(UpdateContaComandaRequest $request, Comanda $comanda): RedirectResponse
    {
        DB::transaction(function () use ($request, $comanda): void {
            $conta = Comanda::query()->lockForUpdate()->findOrFail($comanda->id);

            if (! $conta->ativa || $conta->status !== StatusComanda::Aberta) {
                throw ValidationException::withMessages([
                    'comanda' => 'Somente comandas abertas podem ter os valores alterados.',
                ]);
            }

            $conta->update([
                'servico_percentual' => $request->integer('servico_percentual'),
                'couvert_por_pessoa_centavos' => $request->dinheiro('couvert'),
                'desconto_centavos' => $request->dinheiro('desconto'),
                'acrescimo_centavos' => $request->dinheiro('acrescimo'),
            ]);
        });

        return back()->with('success', 'Valores da conta atualizados.');
    }
}
