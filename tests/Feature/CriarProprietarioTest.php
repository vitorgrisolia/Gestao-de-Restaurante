<?php

namespace Tests\Feature;

use App\Models\User;
use App\PapelUsuario;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CriarProprietarioTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_cria_primeiro_proprietario_com_senha_protegida_e_email_verificado(): void
    {
        $this->artisan('usuario:criar-proprietario')
            ->expectsQuestion('Nome do proprietário', 'Responsável Teste')
            ->expectsQuestion('E-mail do proprietário', 'ADMIN@example.test')
            ->expectsQuestion('Senha (mínimo de 12 caracteres)', 'SenhaForte123!')
            ->expectsQuestion('Confirme a senha', 'SenhaForte123!')
            ->assertSuccessful();

        $usuario = User::query()->sole();
        $this->assertSame('admin@example.test', $usuario->email);
        $this->assertSame(PapelUsuario::Proprietario, $usuario->papel);
        $this->assertNotNull($usuario->email_verified_at);
        $this->assertTrue(Hash::check('SenhaForte123!', $usuario->password));
    }

    public function test_nao_altera_conta_quando_ja_existe_proprietario(): void
    {
        $existente = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $senhaAnterior = $existente->password;

        $this->artisan('usuario:criar-proprietario')
            ->expectsOutput('Já existe um proprietário. Use o cadastro de usuários do sistema.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($senhaAnterior, $existente->fresh()->password);
    }

    public function test_nao_cria_proprietario_sem_terminal_interativo(): void
    {
        $this->artisan('usuario:criar-proprietario', ['--no-interaction' => true])
            ->expectsOutput('Execute este comando em um terminal interativo para informar a senha com segurança.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    /** @return array<string, array{string, string, string}> */
    public static function dadosInvalidos(): array
    {
        return [
            'senha curta' => ['admin@example.test', 'curta', 'curta'],
            'confirmacao diferente' => ['admin@example.test', 'SenhaForte123!', 'OutraSenha123!'],
            'email invalido' => ['email-invalido', 'SenhaForte123!', 'SenhaForte123!'],
        ];
    }

    #[DataProvider('dadosInvalidos')]
    public function test_dados_invalidos_nao_criam_conta(string $email, string $senha, string $confirmacao): void
    {
        $this->artisan('usuario:criar-proprietario')
            ->expectsQuestion('Nome do proprietário', 'Responsável Teste')
            ->expectsQuestion('E-mail do proprietário', $email)
            ->expectsQuestion('Senha (mínimo de 12 caracteres)', $senha)
            ->expectsQuestion('Confirme a senha', $confirmacao)
            ->expectsOutput('Confira nome, e-mail único e senha de pelo menos 12 caracteres com confirmação.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_nao_promove_nem_sobrescreve_usuario_com_email_existente(): void
    {
        $funcionario = User::factory()->create(['email' => 'equipe@example.test', 'papel' => PapelUsuario::Atendente]);

        $this->artisan('usuario:criar-proprietario')
            ->expectsQuestion('Nome do proprietário', 'Responsável Teste')
            ->expectsQuestion('E-mail do proprietário', $funcionario->email)
            ->expectsQuestion('Senha (mínimo de 12 caracteres)', 'SenhaForte123!')
            ->expectsQuestion('Confirme a senha', 'SenhaForte123!')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame(PapelUsuario::Atendente, $funcionario->fresh()->papel);
    }
}
