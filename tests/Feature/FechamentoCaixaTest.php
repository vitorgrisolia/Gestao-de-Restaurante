<?php

namespace Tests\Feature;

use App\FormaPagamento;
use App\Models\Caixa;
use App\Models\Pagamento;
use App\Models\User;
use App\PapelUsuario;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FechamentoCaixaTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_cartao_e_pix_nao_aumentam_dinheiro_esperado_na_gaveta(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        $caixa = Caixa::factory()->create(['valor_abertura_centavos' => 10000]);
        $this->registrarMovimento($caixa, $usuario, FormaPagamento::CartaoCredito, 5000);
        $this->registrarMovimento($caixa, $usuario, FormaPagamento::Pix, 2000);

        $this->actingAs($usuario)->patch(route('caixas.update', $caixa), ['valor_informado' => '100.00'])->assertSessionHasNoErrors();

        $this->assertSame(10000, $caixa->fresh()->valor_esperado_centavos);
        $this->assertSame(0, $caixa->fresh()->diferenca_centavos);
    }

    public function test_dinheiro_e_estorno_compartilham_o_mesmo_calculo_do_painel_e_fechamento(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        $caixa = Caixa::factory()->create(['valor_abertura_centavos' => 10000]);
        $this->registrarMovimento($caixa, $usuario, FormaPagamento::Dinheiro, 5000);
        $this->registrarMovimento($caixa, $usuario, FormaPagamento::Dinheiro, -2000);
        $this->registrarMovimento($caixa, $usuario, FormaPagamento::CartaoCredito, 7000);
        $this->registrarMovimento($caixa, $usuario, FormaPagamento::CartaoCredito, -1000);

        $this->actingAs($usuario)->get(route('caixas.index'))->assertInertia(fn (Assert $page) => $page
            ->where('resumo.saldo_dinheiro_centavos', 13000)
            ->where('resumo.liquido_por_forma.cartao_credito', 6000));
        $this->patch(route('caixas.update', $caixa), ['valor_informado' => '130.00'])->assertSessionHasNoErrors();

        $this->assertSame(13000, $caixa->fresh()->valor_esperado_centavos);
        $this->assertSame(0, $caixa->fresh()->diferenca_centavos);
    }

    public function test_segundo_fechamento_nao_altera_valores_conferidos(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Caixa]);
        $caixa = Caixa::factory()->create();
        $this->actingAs($usuario)->patch(route('caixas.update', $caixa), ['valor_informado' => '100.00'])->assertSessionHasNoErrors();

        $this->patch(route('caixas.update', $caixa), ['valor_informado' => '50.00'])->assertSessionHasErrors('caixa');

        $this->assertSame(10000, $caixa->fresh()->valor_informado_centavos);
    }

    private function registrarMovimento(Caixa $caixa, User $usuario, FormaPagamento $forma, int $valor): void
    {
        $pagamento = Pagamento::factory()->create(['caixa_id' => $caixa->id, 'forma' => $forma, 'valor_centavos' => abs($valor)]);
        $caixa->movimentos()->create(['usuario_id' => $usuario->id, 'pagamento_id' => $pagamento->id, 'tipo' => $valor < 0 ? 'estorno' : 'entrada', 'valor_centavos' => $valor, 'descricao' => 'Movimento de teste', 'registrado_em' => now()]);
    }
}
