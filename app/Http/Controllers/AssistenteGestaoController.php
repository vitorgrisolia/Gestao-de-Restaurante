<?php

namespace App\Http\Controllers;

use App\Actions\ConsultarMetricasGestao;
use App\Http\Requests\ConsultarAssistenteRequest;
use App\Jobs\ResponderConsultaGestao;
use App\PapelUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AssistenteGestaoController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        abort_unless($request->user()->papel === PapelUsuario::Proprietario, 403);

        return redirect()->route('dashboard');
    }

    public function store(ConsultarAssistenteRequest $request, ConsultarMetricasGestao $consultarMetricas): JsonResponse
    {
        $dados = $request->validated();
        $metricas = $consultarMetricas->handle($dados['inicio'], $dados['fim']);

        $consultaId = (string) Str::uuid();
        Cache::store('file')->put(ResponderConsultaGestao::chave($request->user()->id, $consultaId), [
            'estado' => 'pendente', 'pergunta' => $dados['pergunta'], 'metricas' => $metricas,
            'expira_em' => now()->addSeconds(120)->timestamp,
        ], 300);
        ResponderConsultaGestao::dispatch($request->user()->id, $consultaId)->onConnection('assistente')->onQueue('assistente');

        return response()->json(['consulta_url' => route('assistente.show', $consultaId), 'metricas' => $metricas], 202)
            ->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $consulta): JsonResponse
    {
        abort_unless($request->user()->papel === PapelUsuario::Proprietario, 403);
        $chave = ResponderConsultaGestao::chave($request->user()->id, $consulta);
        $resultado = Cache::store('file')->get($chave);
        abort_unless(is_array($resultado), 404);
        if (in_array($resultado['estado'], ['pendente', 'processando'], true) && $resultado['expira_em'] <= now()->timestamp) {
            $resultado['estado'] = 'falhou';
            $resultado['message'] = 'A IA excedeu o tempo de espera. Verifique se o processamento em segundo plano está ativo e tente novamente.';
            unset($resultado['pergunta']);
            Cache::store('file')->put($chave, $resultado, 300);
        }
        unset($resultado['pergunta'], $resultado['expira_em']);
        $status = match ($resultado['estado']) {
            'concluida' => 200,
            'falhou' => 503,
            default => 202,
        };

        return response()->json($resultado, $status)->header('Cache-Control', 'no-store');
    }
}
