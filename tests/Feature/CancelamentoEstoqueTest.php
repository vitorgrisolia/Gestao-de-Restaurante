<?php

namespace Tests\Feature;

use App\Actions\CancelarPedido;
use App\Actions\MovimentarEstoque;
use App\Models\Ingrediente;
use App\Models\MovimentacaoEstoque;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\User;
use App\PapelUsuario;
use App\StatusItemPedido;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CancelamentoEstoqueTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_perda_preserva_baixa_original_e_registra_responsavel_e_horario_do_cancelamento(): void
    {
        $this->travelTo('2026-11-29 12:00:00');
        $vendedor = User::factory()->create();
        $gerente = User::factory()->create(['papel' => PapelUsuario::Gerente]);
        $ingrediente = Ingrediente::factory()->create(['estoque_atual' => 10]);
        $pedido = Pedido::factory()->enviado()->create();
        $item = PedidoItem::factory()->for($pedido)->create(['status' => StatusItemPedido::EmPreparo, 'iniciado_em' => now()]);
        $baixa = app(MovimentarEstoque::class)->handle($ingrediente, $vendedor, 'baixa', -3, 'Venda original', 1500, $item->id);
        $original = $baixa->fresh()->getRawOriginal();
        $this->travel(40)->minutes();

        app(CancelarPedido::class)->handle($pedido, $gerente, 'Cliente desistiu');

        $this->assertSame($original, $baixa->fresh()->getRawOriginal());
        $this->assertSame('7.000', $ingrediente->fresh()->estoque_atual);
        $this->assertSame(-3.0, (float) MovimentacaoEstoque::query()->sum('quantidade'));
        $this->assertDatabaseHas('movimentacoes_estoque', ['tipo' => 'perda', 'quantidade' => -3, 'usuario_id' => $gerente->id, 'registrada_em' => '2026-11-29 12:40:00', 'pedido_item_id' => $item->id, 'custo_unitario_centavos' => 1500]);
        $csv = $this->actingAs($gerente)->get(route('estoque.relatorio'))->streamedContent();
        $this->assertStringContainsString('29/11/2026 12:40', $csv);
        $this->assertStringContainsString('Perda reconhecida da baixa #'.$baixa->id, $csv);
    }
}
