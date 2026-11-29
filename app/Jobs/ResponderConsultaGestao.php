<?php

namespace App\Jobs;

use App\Actions\ConsultarAssistenteLocal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class ResponderConsultaGestao implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $usuarioId, public string $consultaId) {}

    public static function chave(int $usuarioId, string $consultaId): string
    {
        return "assistente:{$usuarioId}:{$consultaId}";
    }

    /**
     * Execute the job.
     */
    public function handle(ConsultarAssistenteLocal $assistente): void
    {
        $cache = Cache::store('file');
        $chave = self::chave($this->usuarioId, $this->consultaId);
        Cache::lock($chave.':processamento', 130)->get(function () use ($assistente, $cache, $chave): void {
            /** @var array{estado:string,pergunta:string,metricas:array<string,mixed>,expira_em:int}|null $consulta */
            $consulta = $cache->get($chave);
            if ($consulta === null || $consulta['estado'] !== 'pendente' || $consulta['expira_em'] <= now()->timestamp) {
                return;
            }
            $consulta['estado'] = 'processando';
            $cache->put($chave, $consulta, 300);
            try {
                $consulta['resposta'] = $assistente->handle($consulta['pergunta'], $consulta['metricas']);
                $consulta['estado'] = 'concluida';
            } catch (RuntimeException $exception) {
                $consulta['message'] = $exception->getMessage();
                $consulta['estado'] = 'falhou';
            }
            unset($consulta['pergunta']);
            $cache->put($chave, $consulta, 300);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $chave = self::chave($this->usuarioId, $this->consultaId);
        $consulta = Cache::store('file')->get($chave);
        if (is_array($consulta) && ($consulta['estado'] ?? null) !== 'concluida') {
            $consulta['estado'] = 'falhou';
            $consulta['message'] = 'A consulta da IA não foi concluída. Tente novamente.';
            unset($consulta['pergunta']);
            Cache::store('file')->put($chave, $consulta, 300);
        }
    }
}
