<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Features;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::resetPasswords());
    }

    protected function tearDown(): void
    {
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function hostsNaoAutorizados(): array
    {
        return [
            'externo' => ['invasor.example.test'],
            'sufixo externo' => ['restaurante.example.test.invasor.test'],
            'subdominio' => ['outro.restaurante.example.test'],
            'pontos substituidos' => ['restauranteXexampleXtest'],
        ];
    }

    #[DataProvider('hostsNaoAutorizados')]
    public function test_host_nao_autorizado_retorna_400_sem_enviar_link(string $host): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://restaurante.example.test', 'app.debug' => false]);
        Notification::fake();
        $user = User::factory()->create();

        $this->withSession(['_token' => 'csrf-de-teste'])
            ->postJson('https://'.$host.route('password.email', absolute: false), [
                'email' => $user->email,
                '_token' => 'csrf-de-teste',
            ])
            ->assertBadRequest();

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_host_configurado_envia_link_legitimo_e_ignora_host_encaminhado_nao_confiavel(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://restaurante.example.test', 'app.debug' => false]);
        Notification::fake();
        $user = User::factory()->create();

        $this->withSession(['_token' => 'csrf-de-teste'])
            ->withHeaders(['X-Forwarded-Host' => 'invasor.example.test'])
            ->post('https://restaurante.example.test'.route('password.email', absolute: false), [
                'email' => $user->email,
                '_token' => 'csrf-de-teste',
            ])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            $this->assertSame('restaurante.example.test', parse_url($url, PHP_URL_HOST));
            $this->assertSame('https', parse_url($url, PHP_URL_SCHEME));

            return true;
        });
    }

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get(route('password.reset', $notification->token));

            $response->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }

    /** @return array<string, array{bool}> */
    public static function canaisDeRecuperacao(): array
    {
        return ['json' => [true], 'html' => [false]];
    }

    #[DataProvider('canaisDeRecuperacao')]
    public function test_recuperacao_nao_distingue_email_cadastrado_desconhecido_ou_solicitacao_recente(bool $json): void
    {
        $this->freezeTime();
        Notification::fake();
        $user = User::factory()->create();
        $mensagem = 'Se o e-mail estiver cadastrado, você receberá as instruções para redefinir a senha.';

        foreach (['sem-conta@example.test', $user->email, $user->email] as $email) {
            $this->from(route('password.request'));
            $resposta = $json
                ? $this->postJson(route('password.email'), ['email' => $email])
                : $this->post(route('password.email'), ['email' => $email]);

            if ($json) {
                $resposta->assertOk()->assertExactJson(['message' => $mensagem]);
            } else {
                $resposta->assertRedirect(route('password.request'))
                    ->assertSessionHas('status', $mensagem)
                    ->assertSessionHasNoErrors();
            }
        }

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $this->assertDatabaseCount('password_reset_tokens', 1);
    }

    public function test_recuperacao_mantem_validacao_de_email_invalido(): void
    {
        Notification::fake();

        $this->postJson(route('password.email'), ['email' => 'email-invalido'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        Notification::assertNothingSent();
    }
}
