import { usePage } from '@inertiajs/react';
import { LoaderCircle, MessageSquare, Minus, Send } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Auth } from '@/types';

type Metricas = {
    periodo: { inicio: string; fim: string; fuso: string };
    consultado_em: string;
    recebimentos: {
        valor: string;
        pagamentos: number;
        comandas: number;
        media_por_comanda: string | null;
    };
    itens_mais_pedidos: {
        nome: string;
        modalidade: string;
        porcoes: number;
        valor_bruto: string;
    }[];
    estoque: {
        no_minimo_ou_abaixo: number;
        ingredientes: {
            nome: string;
            saldo: string;
            minimo: string;
            unidade: string;
        }[];
    };
    fontes: string[];
};

type Consulta = {
    pergunta: string;
    resposta?: string;
    erro?: string;
    metricas: Metricas;
};
type Retorno = {
    consulta_url?: string;
    resposta?: string;
    message?: string;
    errors?: Record<string, string[]>;
    metricas?: Metricas;
};
type ConfigChat = {
    hoje: string;
    agora: string;
    fuso: string;
    perguntarUrl: string;
};

function dataLegivel(data: string): string {
    return data.split('-').reverse().join('/');
}

function DadosConsultados({ metricas }: { metricas: Metricas }) {
    return (
        <details className="rounded-lg border p-3">
            <summary className="cursor-pointer font-medium">
                Conferir números e fontes
            </summary>
            <div className="grid gap-4 pt-4">
                <p className="text-sm text-muted-foreground">
                    Período: {dataLegivel(metricas.periodo.inicio)} a{' '}
                    {dataLegivel(metricas.periodo.fim)} ({metricas.periodo.fuso}
                    ). Consultado em{' '}
                    {new Date(metricas.consultado_em).toLocaleString('pt-BR')}.
                </p>
                <dl className="grid gap-3 sm:grid-cols-2">
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Recebimentos no período
                        </dt>
                        <dd className="font-semibold">
                            {metricas.recebimentos.valor}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Média recebida por comanda
                        </dt>
                        <dd className="font-semibold">
                            {metricas.recebimentos.media_por_comanda ??
                                'Sem recebimentos'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Pagamentos / comandas com pagamento
                        </dt>
                        <dd>
                            {metricas.recebimentos.pagamentos} /{' '}
                            {metricas.recebimentos.comandas}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-sm text-muted-foreground">
                            Ingredientes no mínimo ou abaixo, agora
                        </dt>
                        <dd>{metricas.estoque.no_minimo_ou_abaixo}</dd>
                    </div>
                </dl>
                <div className="grid gap-2">
                    <h3 className="font-medium">
                        Itens mais pedidos — até 5 grupos
                    </h3>
                    {metricas.itens_mais_pedidos.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nenhum item enviado à produção no período.
                        </p>
                    ) : (
                        <ul className="grid gap-2 text-sm">
                            {metricas.itens_mais_pedidos.map((item, indice) => (
                                <li key={indice}>
                                    {item.nome} ({item.modalidade}):{' '}
                                    {item.porcoes} porções · {item.valor_bruto}{' '}
                                    bruto
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                <div className="grid gap-2">
                    <h3 className="font-medium">
                        Estoque para reposição — até 10 ingredientes
                    </h3>
                    {metricas.estoque.ingredientes.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Nenhum ingrediente ativo no mínimo ou abaixo.
                        </p>
                    ) : (
                        <ul className="grid gap-2 text-sm">
                            {metricas.estoque.ingredientes.map(
                                (item, indice) => (
                                    <li key={indice}>
                                        {item.nome}: saldo {item.saldo}{' '}
                                        {item.unidade} · mínimo {item.minimo}{' '}
                                        {item.unidade}
                                    </li>
                                ),
                            )}
                        </ul>
                    )}
                </div>
                <ul className="grid gap-2 text-xs text-muted-foreground">
                    {metricas.fontes.map((fonte) => (
                        <li key={fonte}>{fonte}</li>
                    ))}
                </ul>
            </div>
        </details>
    );
}

export default function ChatGestao() {
    const { auth, chatGestao } = usePage<{
        auth: Auth;
        chatGestao: ConfigChat | null;
    }>().props;

    if (auth.user.papel !== 'proprietario' || !chatGestao) {
        return null;
    }

    return <PainelChat key={auth.user.id} {...chatGestao} />;
}

function PainelChat({
    hoje: hojeServidor,
    agora,
    fuso,
    perguntarUrl,
}: ConfigChat) {
    const [hoje, setHoje] = useState(hojeServidor);
    const [aberto, setAberto] = useState(false);
    const [inicio, setInicio] = useState(hojeServidor);
    const [fim, setFim] = useState(hojeServidor);
    const periodoPersonalizado = useRef(false);
    const [pergunta, setPergunta] = useState('');
    const [consultas, setConsultas] = useState<Consulta[]>([]);
    const [enviando, setEnviando] = useState(false);
    const [erro, setErro] = useState('');
    const requisicao = useRef<AbortController | null>(null);
    const botaoChat = useRef<HTMLButtonElement>(null);
    const campoPergunta = useRef<HTMLTextAreaElement>(null);
    const fimConversa = useRef<HTMLDivElement>(null);

    useEffect(() => () => requisicao.current?.abort(), []);

    useEffect(() => {
        const diferencaRelogio = Date.parse(agora) - Date.now();
        const atualizarDia = () => {
            const data = new Intl.DateTimeFormat('sv-SE', {
                timeZone: fuso,
            }).format(new Date(Date.now() + diferencaRelogio));
            setHoje(data);
            if (!periodoPersonalizado.current) {
                setInicio(data);
                setFim(data);
            }
        };
        const intervalo = window.setInterval(atualizarDia, 30_000);
        window.addEventListener('focus', atualizarDia);
        return () => {
            window.clearInterval(intervalo);
            window.removeEventListener('focus', atualizarDia);
        };
    }, [agora, fuso]);

    useEffect(() => {
        if (aberto) {
            campoPergunta.current?.focus();
        }
    }, [aberto]);

    useEffect(() => {
        if (aberto) {
            fimConversa.current?.scrollIntoView({ block: 'nearest' });
        }
    }, [consultas, aberto]);

    function minimizar() {
        setAberto(false);
        botaoChat.current?.focus();
    }

    async function enviar(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (requisicao.current) {
            return;
        }

        const controller = new AbortController();
        requisicao.current = controller;
        setEnviando(true);
        setErro('');
        const limite = window.setTimeout(() => controller.abort(), 135_000);

        try {
            const token = document.cookie
                .split('; ')
                .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);
            let resposta = await fetch(perguntarUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': token ? decodeURIComponent(token) : '',
                },
                body: JSON.stringify({ pergunta, inicio, fim }),
                signal: controller.signal,
            });

            if (resposta.status === 401 || resposta.status === 419) {
                setErro(
                    'Sua sessão expirou. Atualize a página e entre novamente.',
                );
                return;
            }
            if (resposta.status === 429) {
                setErro('Aguarde um minuto antes de enviar outra pergunta.');
                return;
            }
            if (resposta.status === 403) {
                setErro('Somente o proprietário pode consultar o assistente.');
                return;
            }

            let dados: Retorno = await resposta.json();
            while (resposta.status === 202 && dados.consulta_url) {
                const consultaUrl = dados.consulta_url;
                await new Promise<void>((resolve, reject) => {
                    const cancelar = () => {
                        window.clearTimeout(espera);
                        reject(new Error('Consulta encerrada'));
                    };
                    const espera = window.setTimeout(() => {
                        controller.signal.removeEventListener(
                            'abort',
                            cancelar,
                        );
                        resolve();
                    }, 1000);
                    controller.signal.addEventListener('abort', cancelar, {
                        once: true,
                    });
                    if (controller.signal.aborted) {
                        cancelar();
                    }
                });
                resposta = await fetch(consultaUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                const retorno: Retorno = await resposta.json();
                dados = { ...retorno, consulta_url: consultaUrl };
            }
            if (dados.metricas) {
                setConsultas((anteriores) => [
                    ...anteriores.slice(-9),
                    {
                        pergunta,
                        resposta: dados.resposta,
                        erro: resposta.ok ? undefined : dados.message,
                        metricas: dados.metricas!,
                    },
                ]);
            }
            if (!resposta.ok) {
                setErro(
                    dados.errors
                        ? Object.values(dados.errors).flat().join(' ')
                        : (dados.message ??
                              'Não foi possível consultar o assistente.'),
                );
                return;
            }
            setPergunta('');
        } catch {
            setErro(
                'Não foi possível concluir a consulta. Verifique a conexão e tente novamente.',
            );
        } finally {
            window.clearTimeout(limite);
            requisicao.current = null;
            setEnviando(false);
        }
    }

    return (
        <>
            <Button
                ref={botaoChat}
                type="button"
                className="fixed right-4 bottom-4 z-40 h-12 rounded-2xl px-5 shadow-lg shadow-primary/15"
                aria-expanded={aberto}
                aria-controls="chat-gestao"
                onClick={() => (aberto ? minimizar() : setAberto(true))}
            >
                <MessageSquare className="size-4" />
                {aberto ? 'Minimizar chat' : 'Chat de gestão'}
            </Button>
            <div hidden={!aberto}>
                <aside
                    id="chat-gestao"
                    aria-labelledby="chat-gestao-titulo"
                    className="fixed right-2 bottom-20 z-40 flex h-[min(42rem,calc(100dvh-6rem))] w-[min(28rem,calc(100vw-1rem))] flex-col overflow-hidden rounded-2xl border bg-background text-foreground shadow-2xl shadow-black/15 sm:right-4"
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            event.preventDefault();
                            minimizar();
                        }
                    }}
                >
                    <header className="flex shrink-0 items-center justify-between gap-3 border-b bg-card p-4">
                        <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground">
                            <MessageSquare className="size-5" />
                        </span>
                        <div className="flex-1">
                            <h2
                                id="chat-gestao-titulo"
                                className="font-semibold"
                            >
                                Chat de gestão
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Assistente com IA local
                            </p>
                        </div>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            aria-label="Minimizar chat"
                            onClick={minimizar}
                        >
                            <Minus className="size-4" />
                        </Button>
                    </header>
                    <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain p-4">
                        <p className="text-xs text-muted-foreground">
                            Pergunte sobre recebimentos, itens mais pedidos e
                            estoque. Cada pergunta é independente. As últimas 10
                            consultas permanecem ao navegar entre telas;
                            recarregar a página encerra a conversa.
                        </p>
                        <section
                            aria-label="Consultas realizadas"
                            role="log"
                            aria-live="polite"
                            className="grid gap-4"
                        >
                            {consultas.length === 0 && (
                                <p className="rounded-lg bg-muted p-3 text-sm">
                                    Olá! Escolha o período abaixo e faça sua
                                    pergunta sobre o restaurante.
                                </p>
                            )}
                            {consultas.map((consulta, indice) => (
                                <Card key={indice}>
                                    <CardHeader>
                                        <CardTitle className="text-sm break-words">
                                            {consulta.pergunta}
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="grid gap-4">
                                        {consulta.resposta && (
                                            <p className="text-sm whitespace-pre-wrap">
                                                {consulta.resposta}
                                            </p>
                                        )}
                                        {consulta.erro && (
                                            <p className="text-sm text-muted-foreground">
                                                A IA não respondeu. Confira os
                                                números calculados pelo sistema
                                                abaixo.
                                            </p>
                                        )}
                                        <DadosConsultados
                                            metricas={consulta.metricas}
                                        />
                                    </CardContent>
                                </Card>
                            ))}
                            {enviando && (
                                <p
                                    role="status"
                                    className="flex items-center gap-2 text-sm text-muted-foreground"
                                >
                                    <LoaderCircle className="size-4 animate-spin" />
                                    Consultando a IA local…
                                </p>
                            )}
                        </section>
                        <div ref={fimConversa} />
                    </div>
                    <form
                        onSubmit={enviar}
                        className="grid max-h-[60%] shrink-0 gap-3 overflow-y-auto border-t p-4"
                    >
                        <details>
                            <summary className="cursor-pointer text-xs font-medium">
                                Período: {dataLegivel(inicio)} a{' '}
                                {dataLegivel(fim)}
                            </summary>
                            <div className="grid grid-cols-2 gap-3 pt-3">
                                <div className="grid gap-2">
                                    <Label htmlFor="chat-inicio">
                                        Data inicial
                                    </Label>
                                    <Input
                                        id="chat-inicio"
                                        type="date"
                                        required
                                        value={inicio}
                                        max={hoje}
                                        disabled={enviando}
                                        onChange={(event) => {
                                            periodoPersonalizado.current = true;
                                            setInicio(event.target.value);
                                        }}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="chat-fim">Data final</Label>
                                    <Input
                                        id="chat-fim"
                                        type="date"
                                        required
                                        value={fim}
                                        min={inicio}
                                        max={hoje}
                                        disabled={enviando}
                                        onChange={(event) => {
                                            periodoPersonalizado.current = true;
                                            setFim(event.target.value);
                                        }}
                                    />
                                </div>
                            </div>
                        </details>
                        <div className="flex flex-wrap gap-2">
                            {[
                                [
                                    'Recebimentos',
                                    'Resuma os recebimentos do período.',
                                ],
                                [
                                    'Mais pedidos',
                                    'Quais itens tiveram mais pedidos?',
                                ],
                                [
                                    'Estoque',
                                    'Quais ingredientes precisam de reposição?',
                                ],
                            ].map(([rotulo, sugestao]) => (
                                <Button
                                    key={rotulo}
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={enviando}
                                    onClick={() => {
                                        setPergunta(sugestao);
                                        campoPergunta.current?.focus();
                                    }}
                                >
                                    {rotulo}
                                </Button>
                            ))}
                        </div>
                        <Label htmlFor="chat-pergunta" className="sr-only">
                            Sua pergunta
                        </Label>
                        <textarea
                            ref={campoPergunta}
                            id="chat-pergunta"
                            required
                            maxLength={2000}
                            rows={2}
                            value={pergunta}
                            disabled={enviando}
                            className="w-full resize-none rounded-md border bg-transparent px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50"
                            placeholder="Pergunte sobre o restaurante…"
                            onChange={(event) =>
                                setPergunta(event.target.value)
                            }
                        />
                        {erro && (
                            <p
                                role="alert"
                                className="text-xs text-destructive"
                            >
                                {erro}
                            </p>
                        )}
                        <div className="flex items-center justify-between gap-3">
                            <p className="text-xs text-muted-foreground">
                                Confira números e fontes. O estoque é sempre o
                                atual.
                            </p>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={enviando || !pergunta.trim()}
                            >
                                {enviando ? (
                                    <LoaderCircle className="size-4 animate-spin" />
                                ) : (
                                    <Send className="size-4" />
                                )}
                                Enviar
                            </Button>
                        </div>
                    </form>
                </aside>
            </div>
        </>
    );
}
