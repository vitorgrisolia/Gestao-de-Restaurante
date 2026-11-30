import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    ChefHat,
    CircleAlert,
    CreditCard,
    Package,
    Pause,
    Play,
    RefreshCw,
    Server,
    Users,
    Utensils,
    BookOpen,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import type { Auth } from '@/types';

type Secao = {
    id: string;
    titulo: string;
    descricao: string;
    url: string;
    indicadores: Record<string, number | string>;
};
const icones: Record<string, typeof Utensils> = {
    salao: Utensils,
    producao: ChefHat,
    caixa: CreditCard,
    estoque: Package,
    cardapio: BookOpen,
    setores: ChefHat,
    usuarios: Users,
    infraestrutura: Server,
};
const destaques = [
    {
        secao: 'salao',
        indicador: 'Mesas ocupadas',
        titulo: 'Mesas em atendimento',
        cor: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
    },
    {
        secao: 'caixa',
        indicador: 'Recebido hoje',
        titulo: 'Recebimentos de hoje',
        cor: 'bg-lime-100 text-lime-800 dark:bg-lime-900/50 dark:text-lime-200',
    },
    {
        secao: 'producao',
        indicador: 'Em preparo',
        titulo: 'Itens em preparo',
        cor: 'bg-orange-100 text-orange-800 dark:bg-orange-900/50 dark:text-orange-200',
    },
    {
        secao: 'estoque',
        indicador: 'No mínimo ou abaixo',
        titulo: 'Ingredientes para repor',
        cor: 'bg-sky-100 text-sky-800 dark:bg-sky-900/50 dark:text-sky-200',
    },
];

export default function Dashboard({
    secoes,
    atualizadoEm,
}: {
    secoes: Secao[];
    atualizadoEm: string;
}) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const [filtro, setFiltro] = useState('todas');
    const [automatico, setAutomatico] = useState(true);
    const [atualizando, setAtualizando] = useState(false);
    const { start, stop } = usePoll(30000, {
        only: ['secoes', 'atualizadoEm'],
    });
    const resumo = destaques.flatMap((destaque) => {
        const secao = secoes.find((item) => item.id === destaque.secao);
        return secao && secao.indicadores[destaque.indicador] !== undefined
            ? [
                  {
                      ...destaque,
                      valor: secao.indicadores[destaque.indicador],
                      url: secao.url,
                  },
              ]
            : [];
    });
    const operacao = ['salao', 'producao', 'caixa'];
    const visiveis = secoes.filter(
        (secao) =>
            filtro === 'todas' ||
            (filtro === 'operacao'
                ? operacao.includes(secao.id)
                : !operacao.includes(secao.id)),
    );
    const alertas = secoes.flatMap((secao) => {
        const atraso =
            secao.id === 'producao'
                ? Number(secao.indicadores['Recebidos há mais de 15 min'])
                : 0;
        const reposicao =
            secao.id === 'estoque'
                ? Number(secao.indicadores['No mínimo ou abaixo'])
                : 0;
        if (atraso > 0) {
            return [
                {
                    titulo: `${atraso} ${atraso === 1 ? 'item aguardando' : 'itens aguardando'} há mais de 15 min`,
                    detalhe: 'Confira a fila de produção.',
                    url: secao.url,
                },
            ];
        }
        if (reposicao > 0) {
            return [
                {
                    titulo: `${reposicao} ${reposicao === 1 ? 'ingrediente' : 'ingredientes'} no mínimo ou abaixo`,
                    detalhe: 'Planeje a reposição do estoque.',
                    url: secao.url,
                },
            ];
        }
        return [];
    });

    function atualizar() {
        if (atualizando) {
            return;
        }
        router.reload({
            only: ['secoes', 'atualizadoEm'],
            onStart: () => setAtualizando(true),
            onFinish: () => setAtualizando(false),
        });
    }

    return (
        <>
            <Head title="Visão geral" />
            <div className="page-enter flex flex-1 flex-col gap-7 p-4 pb-24 md:p-7 md:pb-24">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="grid gap-2">
                        <p className="text-xs font-semibold tracking-[0.14em] text-primary uppercase">
                            Painel do restaurante
                        </p>
                        <h1 className="text-3xl font-semibold md:text-4xl">
                            Olá, {auth.user.name.split(' ')[0]}
                            <span className="text-primary">.</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Tudo o que acontece no seu restaurante, em um só
                            lugar.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="ghost"
                            size="sm"
                            aria-pressed={automatico}
                            onClick={() => {
                                if (automatico) {
                                    stop();
                                } else {
                                    start();
                                }
                                setAutomatico(!automatico);
                            }}
                        >
                            {automatico ? (
                                <Pause className="size-3.5" />
                            ) : (
                                <Play className="size-3.5" />
                            )}
                            {automatico
                                ? 'Pausar atualizações'
                                : 'Retomar atualizações'}
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={atualizando}
                            onClick={atualizar}
                        >
                            <RefreshCw
                                className={cn(
                                    'size-3.5',
                                    atualizando && 'motion-safe:animate-spin',
                                )}
                            />
                            <span className="hidden sm:inline">Atualizar</span>
                        </Button>
                    </div>
                </header>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                    <span
                        className={cn(
                            'size-1.5 rounded-full',
                            automatico ? 'bg-emerald-500' : 'bg-slate-400',
                        )}
                    />
                    <span>
                        {automatico
                            ? 'Atualização a cada 30 segundos'
                            : 'Atualização automática pausada'}
                    </span>
                    <span className="text-border">/</span>
                    <span>
                        Dados de{' '}
                        {new Date(atualizadoEm).toLocaleString('pt-BR')}
                    </span>
                </div>
                {resumo.length > 0 && (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {resumo.map((item) => {
                            const Icone = icones[item.secao];
                            return (
                                <Link
                                    key={item.secao}
                                    href={item.url}
                                    className="group rounded-2xl border bg-card p-5 shadow-xs transition-all hover:border-primary/40 hover:shadow-md focus-visible:outline-2 focus-visible:outline-primary"
                                >
                                    <div className="flex items-center justify-between">
                                        <span
                                            className={cn(
                                                'flex size-10 items-center justify-center rounded-xl',
                                                item.cor,
                                            )}
                                        >
                                            <Icone className="size-5" />
                                        </span>
                                        <ArrowUpRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                                    </div>
                                    <p className="mt-5 text-3xl font-semibold tracking-tight tabular-nums">
                                        {item.valor}
                                    </p>
                                    <p className="mt-1.5 text-xs font-medium text-muted-foreground">
                                        {item.titulo}
                                    </p>
                                </Link>
                            );
                        })}
                    </div>
                )}
                {alertas.length > 0 && (
                    <section
                        aria-label="Pontos de atenção"
                        className="grid gap-3 rounded-2xl border border-amber-200/80 bg-amber-50/70 p-5 dark:border-amber-900 dark:bg-amber-950/20"
                    >
                        <div className="flex items-center gap-2 text-sm font-semibold text-amber-900 dark:text-amber-200">
                            <CircleAlert className="size-4" />
                            Vale conferir agora
                        </div>
                        <div className="grid gap-2 md:grid-cols-2">
                            {alertas.map((alerta) => (
                                <Link
                                    key={alerta.titulo}
                                    href={alerta.url}
                                    className="flex items-center justify-between gap-3 rounded-xl bg-background/70 px-4 py-3 text-sm transition-colors hover:bg-background"
                                >
                                    <div>
                                        <p className="font-medium">
                                            {alerta.titulo}
                                        </p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            {alerta.detalhe}
                                        </p>
                                    </div>
                                    <ArrowRight className="size-4 shrink-0" />
                                </Link>
                            ))}
                        </div>
                    </section>
                )}
                <section className="grid gap-5">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-xl font-semibold">
                                Sua operação
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Resumos e atalhos para o dia a dia.
                            </p>
                        </div>
                        <div
                            className="flex gap-1 rounded-xl border bg-card p-1"
                            role="group"
                            aria-label="Filtrar áreas"
                        >
                            {[
                                ['todas', 'Todas as áreas'],
                                ['operacao', 'Operação'],
                                ['gestao', 'Gestão'],
                            ].map(([valor, nome]) => (
                                <button
                                    key={valor}
                                    type="button"
                                    aria-pressed={filtro === valor}
                                    onClick={() => setFiltro(valor)}
                                    className={cn(
                                        'rounded-lg px-3 py-2 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-primary',
                                        filtro === valor
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-accent',
                                    )}
                                >
                                    {nome}
                                </button>
                            ))}
                        </div>
                    </div>
                    <div className="grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {visiveis.map((secao) => {
                            const Icone = icones[secao.id] ?? Server;
                            return (
                                <Card
                                    key={secao.id}
                                    className="gap-0 overflow-hidden py-0"
                                >
                                    <div className="flex items-center gap-3 border-b bg-muted/30 px-5 py-4">
                                        <span className="flex size-9 items-center justify-center rounded-xl border bg-card text-primary">
                                            <Icone className="size-4" />
                                        </span>
                                        <h3 className="text-sm font-semibold">
                                            {secao.titulo}
                                        </h3>
                                    </div>
                                    <CardContent className="flex flex-1 flex-col gap-5 p-5">
                                        <dl className="grid gap-3">
                                            {Object.entries(
                                                secao.indicadores,
                                            ).map(([nome, valor]) => (
                                                <div
                                                    key={nome}
                                                    className="flex items-start justify-between gap-4"
                                                >
                                                    <dt className="text-xs leading-5 text-muted-foreground">
                                                        {nome}
                                                    </dt>
                                                    <dd className="text-right text-sm leading-5 font-semibold tabular-nums">
                                                        {valor}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                        <p className="mt-auto text-[11px] leading-relaxed text-muted-foreground">
                                            {secao.descricao}
                                        </p>
                                        <Button
                                            asChild
                                            variant="outline"
                                            size="sm"
                                            className="w-full justify-between"
                                        >
                                            {secao.id === 'infraestrutura' ? (
                                                <a href={secao.url}>
                                                    Consultar monitoramento
                                                    <ArrowRight className="size-3.5" />
                                                </a>
                                            ) : (
                                                <Link href={secao.url}>
                                                    Acessar{' '}
                                                    {secao.titulo.toLowerCase()}
                                                    <ArrowRight className="size-3.5" />
                                                </Link>
                                            )}
                                        </Button>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                    {visiveis.length === 0 && (
                        <p className="rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground">
                            Nenhuma área disponível neste filtro.
                        </p>
                    )}
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Visão geral', href: dashboard() }],
};
