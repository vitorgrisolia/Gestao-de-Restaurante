<?php

namespace Tests\Feature;

use App\EstadoMesa;
use App\FormaPagamento;
use App\Models\Caixa;
use App\Models\Comanda;
use App\Models\Mesa;
use App\Models\Pagamento;
use App\Models\User;
use App\PapelUsuario;
use App\StatusComanda;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EstornoPagamentoTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, array{EstadoMesa}> */
    public static function estadosDaMesaReutilizada(): array
    {
        return ['ocupada' => [EstadoMesa::Ocupada], 'estado_desatualizado' => [EstadoMesa::Livre]];
    }

    #[DataProvider('estadosDaMesaReutilizada')]
    public function test_mesa_reutilizada_impede_estorno_sem_alterar_o_atendimento_atual(EstadoMesa $estado): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Gerente]);
        $caixa = Caixa::factory()->create();
        $mesa = Mesa::factory()->create(['estado' => $estado]);
        $antiga = Comanda::factory()->for($mesa)->create(['ativa' => null, 'status' => StatusComanda::Fechada, 'fechada_em' => now()]);
        $atual = Comanda::factory()->for($mesa)->create();
        $pagamento = Pagamento::factory()->create(['comanda_id' => $antiga->id, 'caixa_id' => $caixa->id]);

        $this->actingAs($usuario)->post(route('pagamentos.estornos.store', $pagamento), ['motivo' => 'Pagamento registrado incorretamente'])->assertSessionHasErrors('pagamento');

        $this->assertNull($pagamento->fresh()->estornado_em);
        $this->assertSame(StatusComanda::Fechada, $antiga->fresh()->status);
        $this->assertTrue($atual->fresh()->ativa);
        $this->assertSame($estado, $mesa->fresh()->estado);
        $this->assertDatabaseCount('movimentos_caixa', 0);
    }

    public function test_estorno_de_pagamento_antigo_movimenta_caixa_atual_e_preserva_fechamento_anterior(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Gerente]);
        $anterior = Caixa::factory()->create(['aberto' => false, 'valor_esperado_centavos' => 12000, 'valor_informado_centavos' => 12000, 'diferenca_centavos' => 0, 'fechado_em' => now()->subDay()]);
        $atual = Caixa::factory()->create();
        $mesa = Mesa::factory()->create(['estado' => EstadoMesa::Livre]);
        $comanda = Comanda::factory()->for($mesa)->create(['ativa' => null, 'status' => StatusComanda::Fechada, 'fechada_em' => now()->subDay()]);
        $pagamento = Pagamento::factory()->create(['comanda_id' => $comanda->id, 'caixa_id' => $anterior->id, 'forma' => FormaPagamento::Dinheiro, 'valor_centavos' => 2000]);

        $this->actingAs($usuario)->post(route('pagamentos.estornos.store', $pagamento), ['motivo' => 'Devolução solicitada pelo cliente'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('movimentos_caixa', ['caixa_id' => $atual->id, 'pagamento_id' => $pagamento->id, 'tipo' => 'estorno', 'valor_centavos' => -2000]);
        $this->assertSame(0, $anterior->movimentos()->count());
        $this->assertSame(12000, $anterior->fresh()->valor_esperado_centavos);
        $this->assertSame(0, $anterior->fresh()->diferenca_centavos);
        $this->assertSame($anterior->id, $pagamento->fresh()->caixa_id);
        $this->assertSame($usuario->id, $pagamento->fresh()->estornado_por_id);
        $this->assertSame(StatusComanda::Aberta, $comanda->fresh()->status);
        $this->assertSame(EstadoMesa::Ocupada, $mesa->fresh()->estado);
    }

    public function test_estorno_sem_caixa_aberto_nao_altera_pagamento(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $caixa = Caixa::factory()->create(['aberto' => false, 'fechado_em' => now()]);
        $pagamento = Pagamento::factory()->create(['caixa_id' => $caixa->id]);

        $this->actingAs($usuario)->post(route('pagamentos.estornos.store', $pagamento), ['motivo' => 'Devolução solicitada'])->assertSessionHasErrors('caixa');

        $this->assertNull($pagamento->fresh()->estornado_em);
        $this->assertDatabaseCount('movimentos_caixa', 0);
    }

    public function test_mesmo_pagamento_so_pode_ser_estornado_uma_vez(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $caixa = Caixa::factory()->create();
        $pagamento = Pagamento::factory()->create(['caixa_id' => $caixa->id]);

        $this->actingAs($usuario)->post(route('pagamentos.estornos.store', $pagamento), ['motivo' => 'Pagamento em duplicidade'])->assertSessionHasNoErrors();
        $this->post(route('pagamentos.estornos.store', $pagamento), ['motivo' => 'Segunda tentativa de estorno'])->assertSessionHasErrors('pagamento');

        $this->assertDatabaseCount('movimentos_caixa', 1);
        $this->assertSame('Pagamento em duplicidade', $pagamento->fresh()->motivo_estorno);
    }

    public function test_operador_de_caixa_nao_tem_permissao_para_estornar(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        $pagamento = Pagamento::factory()->create();

        $this->actingAs($usuario)->post(route('pagamentos.estornos.store', $pagamento), ['motivo' => 'Pagamento em duplicidade'])->assertForbidden();

        $this->assertNull($pagamento->fresh()->estornado_em);
    }
}
