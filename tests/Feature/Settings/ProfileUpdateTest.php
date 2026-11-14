<?php

namespace Tests\Feature\Settings;

use App\Models\Caixa;
use App\Models\Comanda;
use App\Models\ImpressaoProducao;
use App\Models\Ingrediente;
use App\Models\Inventario;
use App\Models\MovimentacaoEstoque;
use App\Models\MovimentoCaixa;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\User;
use App\PapelUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{class-string, string}> */
    public static function referenciasDeAuditoria(): array
    {
        return [
            'comanda' => [Comanda::class, 'aberta_por_id'],
            'pedido' => [Pedido::class, 'criado_por_id'],
            'cancelamento_item' => [PedidoItem::class, 'cancelado_por_id'],
            'preparo' => [PedidoItem::class, 'iniciado_por_id'],
            'pronto' => [PedidoItem::class, 'pronto_por_id'],
            'entrega' => [PedidoItem::class, 'entregue_por_id'],
            'pagamento' => [Pagamento::class, 'recebido_por_id'],
            'estorno' => [Pagamento::class, 'estornado_por_id'],
            'abertura_caixa' => [Caixa::class, 'aberto_por_id'],
            'fechamento_caixa' => [Caixa::class, 'fechado_por_id'],
            'impressao' => [ImpressaoProducao::class, 'solicitada_por_id'],
            'inicio_inventario' => [Inventario::class, 'iniciado_por_id'],
            'conclusao_inventario' => [Inventario::class, 'concluido_por_id'],
            'movimento_caixa' => [MovimentoCaixa::class, 'usuario_id'],
            'movimento_estoque' => [MovimentacaoEstoque::class, 'usuario_id'],
        ];
    }

    /** @param class-string $modelo */
    #[DataProvider('referenciasDeAuditoria')]
    public function test_conta_com_historico_nao_e_excluida_e_preserva_sessao(string $modelo, string $coluna): void
    {
        $usuario = User::factory()->create();
        $dados = [$coluna => $usuario->id];
        if ($modelo === Inventario::class) {
            $dados += ['iniciado_por_id' => $coluna === 'iniciado_por_id' ? $usuario->id : User::factory()->create()->id, 'iniciado_em' => now()];
        }
        if ($modelo === MovimentacaoEstoque::class) {
            $dados += ['ingrediente_id' => Ingrediente::factory()->create()->id, 'tipo' => 'entrada', 'quantidade' => 1, 'saldo_anterior' => 0, 'saldo_posterior' => 1, 'registrada_em' => now()];
        }
        $registro = $modelo::factory()->create($dados);

        $this->actingAs($usuario)->from(route('profile.edit'))->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))->assertSessionHasErrors(['password' => 'Esta conta possui registros de operação e não pode ser excluída. O histórico precisa ser preservado para auditoria.']);

        $this->assertAuthenticatedAs($usuario);
        $this->assertModelExists($usuario);
        $this->assertModelExists($registro);
        $this->assertSame($usuario->id, $registro->fresh()->getAttribute($coluna));
    }

    public function test_ultimo_proprietario_nao_pode_excluir_a_propria_conta(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);

        $this->actingAs($usuario)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('password');

        $this->assertAuthenticatedAs($usuario);
        $this->assertModelExists($usuario);
    }

    public function test_proprietario_sem_historico_pode_sair_se_outro_proprietario_permanecer(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $outro = User::factory()->create(['papel' => PapelUsuario::Proprietario]);

        $this->actingAs($usuario)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertGuest();
        $this->assertModelMissing($usuario);
        $this->assertModelExists($outro);
    }

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
