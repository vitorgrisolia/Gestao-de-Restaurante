<?php

namespace Tests\Feature;

use App\Actions\ConsultarAssistenteLocal;
use App\Jobs\ResponderConsultaGestao;
use App\Models\User;
use App\PapelUsuario;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class ConsultaGestaoFilaTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-29 12:00:00');
        config(['services.ollama.url' => 'http://127.0.0.1:11434']);
        Http::preventStrayRequests();
    }

    public function test_pergunta_e_enfileirada_sem_bloquear_ou_chamar_ollama_na_requisicao(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);

        $inicio = $this->iniciar($usuario)->assertAccepted()->assertJsonPath('metricas.recebimentos.valor', 'R$ 0,00');
        $this->getJson($inicio->json('consulta_url'))->assertAccepted()->assertJsonPath('estado', 'pendente');
        $this->get(route('salao.index'))->assertOk();

        Queue::assertPushed(ResponderConsultaGestao::class, fn (ResponderConsultaGestao $job): bool => $job->usuarioId === $usuario->id && $job->connection === 'assistente' && $job->queue === 'assistente');
        Http::assertNothingSent();
    }

    public function test_outro_proprietario_nao_acessa_a_consulta(): void
    {
        $primeiro = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $segundo = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $url = $this->iniciar($primeiro)->json('consulta_url');

        $this->actingAs($segundo)->getJson($url)->assertNotFound();
        $this->actingAs(User::factory()->create(['papel' => PapelUsuario::Atendente]))->getJson($url)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_worker_publica_resposta_e_nao_repete_consulta_concluida(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        Http::fake(['127.0.0.1:11434/api/chat' => Http::response(['message' => ['content' => 'Resumo calculado.'], 'done' => true])]);
        $url = $this->iniciar($usuario)->json('consulta_url');
        $job = new ResponderConsultaGestao($usuario->id, basename($url));

        $job->handle(app(ConsultarAssistenteLocal::class));
        $job->handle(app(ConsultarAssistenteLocal::class));

        $this->getJson($url)->assertOk()->assertJsonPath('estado', 'concluida')->assertJsonPath('resposta', 'Resumo calculado.')->assertJsonMissingPath('pergunta');
        Http::assertSentCount(1);
    }

    public function test_timeout_do_ollama_retorna_503_pelo_resultado_em_vez_de_erro_500(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        Http::fake(['127.0.0.1:11434/api/chat' => Http::failedConnection('cURL error 28: Operation timed out')]);
        $url = $this->iniciar($usuario)->json('consulta_url');

        (new ResponderConsultaGestao($usuario->id, basename($url)))->handle(app(ConsultarAssistenteLocal::class));

        $this->getJson($url)->assertServiceUnavailable()->assertJsonPath('estado', 'falhou')->assertJsonPath('metricas.recebimentos.valor', 'R$ 0,00');
        Http::assertSentCount(1);
    }

    public function test_consulta_expira_sem_worker_e_mantem_metricas(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $url = $this->iniciar($usuario)->json('consulta_url');
        $this->travel(121)->seconds();

        $this->getJson($url)->assertServiceUnavailable()->assertJsonPath('estado', 'falhou')->assertJsonPath('metricas.recebimentos.valor', 'R$ 0,00');
        (new ResponderConsultaGestao($usuario->id, basename($url)))->handle(app(ConsultarAssistenteLocal::class));
        Http::assertNothingSent();
    }

    public function test_falha_do_worker_nao_expoe_diagnostico_interno(): void
    {
        $usuario = User::factory()->create(['papel' => PapelUsuario::Proprietario]);
        $url = $this->iniciar($usuario)->json('consulta_url');

        (new ResponderConsultaGestao($usuario->id, basename($url)))->failed(new RuntimeException('diagnostico-interno'));

        $this->getJson($url)->assertServiceUnavailable()->assertJsonPath('message', 'A consulta da IA não foi concluída. Tente novamente.')->assertJsonMissingPath('pergunta');
        Http::assertNothingSent();
    }

    private function iniciar(User $usuario): TestResponse
    {
        Queue::fake([ResponderConsultaGestao::class]);

        return $this->actingAs($usuario)->postJson(route('assistente.store'), ['pergunta' => 'Resuma os recebimentos.', 'inicio' => '2026-11-29', 'fim' => '2026-11-29']);
    }
}
