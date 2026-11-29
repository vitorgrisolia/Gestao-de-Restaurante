<?php

namespace Tests\Feature;

use App\Actions\CalcularContaComanda;
use App\Models\Caixa;
use App\Models\Comanda;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\User;
use App\PapelUsuario;
use App\StatusItemPedido;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DivisaoPagamentoTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_pagar_todos_os_itens_preserva_saldo_do_servico_e_couvert_ate_quitacao(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([1000, 1000]);
        $comanda->update(['quantidade_pessoas' => 2, 'servico_percentual' => 10, 'couvert_por_pessoa_centavos' => 300]);
        $itens = $comanda->pedidos()->firstOrFail()->itens()->pluck('id')->all();

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'pix', 'tipo_divisao' => 'itens', 'itens' => $itens])->assertSessionHasNoErrors();

        $this->assertSame(800, app(CalcularContaComanda::class)->handle($comanda->fresh())['saldo']);
        $this->assertTrue($comanda->fresh()->ativa);
        $this->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'pix', 'tipo_divisao' => 'valor', 'valor' => '8.00'])->assertSessionHasNoErrors();
        $this->assertSame(0, app(CalcularContaComanda::class)->handle($comanda->fresh())['saldo']);
        $this->assertNull($comanda->fresh()->ativa);
    }

    public function test_item_cancelado_nao_pode_ser_pago(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([1000, 1000]);
        $item = $comanda->pedidos()->firstOrFail()->itens()->firstOrFail();
        $item->update(['status' => StatusItemPedido::Cancelado]);

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'pix', 'tipo_divisao' => 'itens', 'itens' => [$item->id]])->assertSessionHasErrors('itens');

        $this->assertDatabaseCount('pagamentos', 0);
        $this->assertDatabaseCount('movimentos_caixa', 0);
    }

    public function test_item_ja_pago_nao_pode_ser_cobrado_novamente(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([1000, 1000]);
        $item = $comanda->pedidos()->firstOrFail()->itens()->firstOrFail();
        $dados = ['forma_pagamento' => 'pix', 'tipo_divisao' => 'itens', 'itens' => [$item->id]];

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), $dados)->assertSessionHasNoErrors();
        $this->post(route('comandas.pagamentos.store', $comanda), $dados)->assertSessionHasErrors('itens');

        $this->assertDatabaseCount('pagamentos', 1);
        $this->assertTrue($comanda->fresh()->ativa);
    }

    public function test_selecao_com_item_de_outra_comanda_e_rejeitada_por_inteiro(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([1000, 1000]);
        $outroItem = PedidoItem::factory()->create();
        $item = $comanda->pedidos()->firstOrFail()->itens()->firstOrFail();

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'pix', 'tipo_divisao' => 'itens', 'itens' => [$item->id, $outroItem->id]])->assertSessionHasErrors('itens');

        $this->assertDatabaseCount('pagamentos', 0);
    }

    public function test_item_que_excede_saldo_nao_e_marcado_como_totalmente_pago(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([3000]);
        $item = $comanda->pedidos()->firstOrFail()->itens()->firstOrFail();
        Pagamento::factory()->create(['comanda_id' => $comanda->id, 'valor_centavos' => 1000, 'tipo_divisao' => 'valor']);

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'pix', 'tipo_divisao' => 'itens', 'itens' => [$item->id]])->assertSessionHasErrors('itens');

        $this->assertDatabaseCount('pagamentos', 1);
    }

    public function test_divisao_por_valor_em_dinheiro_registra_recebido_e_troco_separadamente(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([10000]);

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'dinheiro', 'tipo_divisao' => 'valor', 'valor' => '30.00', 'valor_recebido' => '50.00', 'itens' => []])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pagamentos', ['comanda_id' => $comanda->id, 'valor_centavos' => 3000, 'valor_recebido_centavos' => 5000, 'troco_centavos' => 2000]);
        $this->assertDatabaseHas('movimentos_caixa', ['tipo' => 'entrada', 'valor_centavos' => 3000]);
    }

    public function test_dinheiro_recebido_insuficiente_nao_registra_pagamento(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([10000]);

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'dinheiro', 'tipo_divisao' => 'valor', 'valor' => '30.00', 'valor_recebido' => '20.00'])->assertSessionHasErrors('valor_recebido');

        $this->assertDatabaseCount('pagamentos', 0);
    }

    public function test_estorno_libera_item_para_novo_pagamento(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Gerente]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([1000, 1000]);
        $item = $comanda->pedidos()->firstOrFail()->itens()->firstOrFail();
        $dados = ['forma_pagamento' => 'pix', 'tipo_divisao' => 'itens', 'itens' => [$item->id]];
        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), $dados)->assertSessionHasNoErrors();
        $pagamento = $comanda->pagamentos()->firstOrFail();

        $this->post(route('pagamentos.estornos.store', $pagamento), ['motivo' => 'Corrigir forma de pagamento'])->assertSessionHasNoErrors();
        $this->post(route('comandas.pagamentos.store', $comanda), $dados)->assertSessionHasNoErrors();

        $this->assertSame(1, $comanda->pagamentos()->whereNull('estornado_em')->count());
        $this->assertSame(1000, (int) $comanda->pagamentos()->whereNull('estornado_em')->sum('valor_centavos'));
    }

    public function test_pagamento_integral_aceita_os_campos_vazios_enviados_pela_tela(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([1000]);

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'pix', 'tipo_divisao' => 'integral', 'valor' => '', 'valor_recebido' => '', 'itens' => []])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('pagamentos', ['comanda_id' => $comanda->id, 'valor_centavos' => 1000]);
        $this->assertNull($comanda->fresh()->ativa);
    }

    /** @param list<int> $valores */
    private function criarComanda(array $valores): Comanda
    {
        $comanda = Comanda::factory()->create();
        $pedido = Pedido::factory()->for($comanda)->create();
        foreach ($valores as $valor) {
            PedidoItem::factory()->for($pedido)->create(['quantidade' => 1, 'preco_unitario_centavos' => $valor]);
        }

        return $comanda;
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function dadosInvalidos(): array
    {
        return [
            'valor_ausente' => [['valor' => null], 'valor'],
            'fracao_de_centavo' => [['valor' => '10.001'], 'valor'],
            'recebido_negativo' => [['valor_recebido' => '-1'], 'valor_recebido'],
            'recebido_em_pix' => [['forma_pagamento' => 'pix'], 'valor_recebido'],
            'selecao_vazia' => [['tipo_divisao' => 'itens', 'itens' => []], 'itens'],
        ];
    }

    /** @param array<string, mixed> $alteracoes */
    #[DataProvider('dadosInvalidos')]
    public function test_pagamento_invalido_nao_altera_o_caixa(array $alteracoes, string $campo): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([10000]);
        $dados = array_replace(['forma_pagamento' => 'dinheiro', 'tipo_divisao' => 'valor', 'valor' => '10.00', 'valor_recebido' => '20.00', 'itens' => []], $alteracoes);

        $this->actingAs($usuario)->post(route('comandas.pagamentos.store', $comanda), $dados)->assertSessionHasErrors($campo);

        $this->assertDatabaseCount('pagamentos', 0);
        $this->assertDatabaseCount('movimentos_caixa', 0);
    }

    public function test_itens_diferentes_podem_quitar_a_comanda_em_pagamentos_separados(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        Caixa::factory()->create();
        $comanda = $this->criarComanda([1000, 1000]);
        $itens = $comanda->pedidos()->firstOrFail()->itens()->orderBy('id')->get();
        $this->actingAs($usuario);

        foreach ($itens as $item) {
            $this->post(route('comandas.pagamentos.store', $comanda), ['forma_pagamento' => 'pix', 'tipo_divisao' => 'itens', 'itens' => [$item->id]])->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('pagamentos', 2);
        $this->assertNull($comanda->fresh()->ativa);
    }
}
