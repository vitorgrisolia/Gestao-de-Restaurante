<?php

namespace Tests\Feature;

use App\Actions\CalcularContaComanda;
use App\Actions\RegistrarPagamento;
use App\FormaPagamento;
use App\Models\Caixa;
use App\Models\Comanda;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\User;
use App\PapelUsuario;
use App\StatusComanda;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContaComandaControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_caixa_atualiza_valores_de_comanda_aberta(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        $comanda = Comanda::factory()->create();

        $this->actingAs($usuario)->patch(route('comandas.conta.update', $comanda), [
            'servico_percentual' => 10, 'couvert' => '5.00', 'desconto' => '2.00', 'acrescimo' => '3.00',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Valores da conta atualizados.');

        $this->assertDatabaseHas('comandas', [
            'id' => $comanda->id, 'servico_percentual' => 10, 'couvert_por_pessoa_centavos' => 500,
            'desconto_centavos' => 200, 'acrescimo_centavos' => 300, 'status' => 'aberta', 'ativa' => true,
        ]);
    }

    /** @return array<string, array{StatusComanda, bool|null}> */
    public static function estadosBloqueados(): array
    {
        return [
            'fechada' => [StatusComanda::Fechada, null],
            'fechada com flag ativa' => [StatusComanda::Fechada, true],
            'cancelada' => [StatusComanda::Cancelada, null],
            'inativa' => [StatusComanda::Aberta, false],
        ];
    }

    #[DataProvider('estadosBloqueados')]
    public function test_rejeita_ajuste_de_comanda_fechada_cancelada_ou_inativa(StatusComanda $status, ?bool $ativa): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        $comanda = Comanda::factory()->create([
            'status' => $status, 'ativa' => $ativa, 'servico_percentual' => 5,
            'couvert_por_pessoa_centavos' => 100, 'desconto_centavos' => 200, 'acrescimo_centavos' => 300,
        ]);

        $this->actingAs($usuario)->patch(route('comandas.conta.update', $comanda), [
            'servico_percentual' => 20, 'couvert' => '50.00', 'desconto' => '20.00', 'acrescimo' => '30.00',
        ])->assertSessionHasErrors(['comanda' => 'Somente comandas abertas podem ter os valores alterados.']);

        $this->assertDatabaseHas('comandas', [
            'id' => $comanda->id, 'servico_percentual' => 5, 'couvert_por_pessoa_centavos' => 100,
            'desconto_centavos' => 200, 'acrescimo_centavos' => 300, 'status' => $status->value, 'ativa' => $ativa,
        ]);
    }

    public function test_pagamento_concluido_apos_vincular_comanda_impede_ajuste(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = Comanda::factory()->create();
        $pedido = Pedido::factory()->for($comanda)->create();
        PedidoItem::factory()->for($pedido)->create(['quantidade' => 1, 'preco_unitario_centavos' => 10000]);

        Route::bind('comanda', function (string $id) use ($usuario): Comanda {
            $vinculada = Comanda::query()->findOrFail($id);
            app(RegistrarPagamento::class)->handle($vinculada, $usuario, FormaPagamento::Pix, 'integral', 0);

            return $vinculada;
        });

        $this->actingAs($usuario)->patch(route('comandas.conta.update', $comanda), [
            'servico_percentual' => 10, 'couvert' => '5.00', 'desconto' => '2.00', 'acrescimo' => '3.00',
        ])->assertSessionHasErrors('comanda');

        $totais = app(CalcularContaComanda::class)->handle($comanda->fresh());
        $this->assertSame(10000, $totais['total']);
        $this->assertSame(10000, $totais['pago']);
        $this->assertSame(0, $totais['saldo']);
        $this->assertDatabaseHas('comandas', ['id' => $comanda->id, 'status' => 'fechada', 'ativa' => null]);
        $this->assertDatabaseCount('pagamentos', 1);
        $this->assertDatabaseCount('movimentos_caixa', 1);
    }

    public function test_atendente_nao_altera_valores_da_conta(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Atendente]);
        $comanda = Comanda::factory()->create();

        $this->actingAs($usuario)->patch(route('comandas.conta.update', $comanda), [
            'servico_percentual' => 10, 'couvert' => '5.00', 'desconto' => '2.00', 'acrescimo' => '3.00',
        ])->assertForbidden();

        $this->assertDatabaseHas('comandas', ['id' => $comanda->id, 'servico_percentual' => 0, 'desconto_centavos' => 0]);
    }
}
