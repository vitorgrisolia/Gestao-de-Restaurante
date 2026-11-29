<?php

namespace Tests\Feature;

use App\Actions\MovimentarEstoque;
use App\Models\Ingrediente;
use App\Models\Inventario;
use App\Models\User;
use App\PapelUsuario;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class InventarioEstoqueTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_inventario_cria_fotografia_e_ajusta_diferenca_contada(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Estoque]);
        $ingrediente = Ingrediente::factory()->create(['estoque_atual' => 8]);
        $this->actingAs($usuario)->post(route('inventarios.store'), ['observacao' => 'Fechamento mensal'])->assertRedirect();
        $inventario = Inventario::query()->firstOrFail();
        $item = $inventario->itens()->firstOrFail();
        $this->actingAs($usuario)->patch(route('inventarios.update', $inventario), ['contagem_referente_inicio' => true, 'itens' => [['id' => $item->id, 'quantidade_contada' => 6.5]]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('6.500', $ingrediente->fresh()->estoque_atual);
        $this->assertDatabaseHas('movimentacoes_estoque', ['ingrediente_id' => $ingrediente->id, 'tipo' => 'inventario']);
        $this->assertSame('concluido', $inventario->fresh()->status);
    }

    public function test_relatorio_csv_exige_permissao_e_contem_cabecalho(): void
    {
        $estoquista = User::factory()->create(['papel' => PapelUsuario::Estoque]);
        $resposta = $this->actingAs($estoquista)->get(route('estoque.relatorio'));
        $resposta->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Ingrediente', $resposta->streamedContent());
    }

    public function test_contagem_apos_venda_exige_confirmacao_da_referencia_sem_alterar_saldo(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Estoque]);
        $ingrediente = Ingrediente::factory()->create(['estoque_atual' => 10]);
        $this->actingAs($usuario)->post(route('inventarios.store'));
        $inventario = Inventario::query()->sole();
        $item = $inventario->itens()->sole();
        app(MovimentarEstoque::class)->handle($ingrediente, $usuario, 'baixa', -2);

        $this->patch(route('inventarios.update', $inventario), ['itens' => [['id' => $item->id, 'quantidade_contada' => 8]]])
            ->assertSessionHasErrors(['contagem_referente_inicio' => 'Confirme que as quantidades representam a referência inicial, considerando os movimentos posteriores.']);

        $this->assertSame('8.000', $ingrediente->fresh()->estoque_atual);
        $this->assertSame('aberto', $inventario->fresh()->status);
        $this->assertDatabaseCount('movimentacoes_estoque', 1);
    }

    public function test_recontar_apos_venda_permite_informar_contagem_fisica_atual_sem_descontar_venda_duas_vezes(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Estoque]);
        $ingrediente = Ingrediente::factory()->create(['estoque_atual' => 10]);
        $this->actingAs($usuario)->post(route('inventarios.store'));
        $inventario = Inventario::query()->sole();
        $item = $inventario->itens()->sole();
        app(MovimentarEstoque::class)->handle($ingrediente, $usuario, 'baixa', -2);

        $this->post(route('inventarios.recontagem', $inventario))->assertSessionHasNoErrors();
        $this->patch(route('inventarios.update', $inventario), ['contagem_referente_inicio' => true, 'itens' => [['id' => $item->id, 'quantidade_contada' => 8]]])->assertSessionHasNoErrors();

        $this->assertSame('8.000', $ingrediente->fresh()->estoque_atual);
        $this->assertSame('concluido', $inventario->fresh()->status);
        $this->assertDatabaseCount('movimentacoes_estoque', 1);
    }
}
