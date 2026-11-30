import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { gruposNavegacao, normalizarBusca } from '@/lib/navegacao';
import type { Auth } from '@/types';

export function BuscaTelas() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const [aberta, setAberta] = useState(false);
    const [busca, setBusca] = useState('');
    const grupos = gruposNavegacao(auth.user.papel).map((grupo) => ({
        ...grupo,
        itens: grupo.itens.filter((item) =>
            normalizarBusca(item.title).includes(normalizarBusca(busca)),
        ),
    }));

    useEffect(() => {
        const atalho = (event: KeyboardEvent) => {
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                setAberta((atual) => !atual);
            }
        };
        window.addEventListener('keydown', atalho);
        return () => window.removeEventListener('keydown', atalho);
    }, []);

    return (
        <>
            <Button
                variant="outline"
                className="h-9 gap-2 border-border/70 bg-background/80 text-muted-foreground sm:w-64 sm:justify-start"
                aria-label="Buscar telas"
                onClick={() => setAberta(true)}
            >
                <Search className="size-4" />
                <span className="hidden sm:inline">Ir para uma tela…</span>
                <kbd className="ml-auto hidden rounded border px-1.5 py-0.5 text-[10px] sm:inline">
                    Ctrl K
                </kbd>
            </Button>
            <Dialog
                open={aberta}
                onOpenChange={(valor) => {
                    setAberta(valor);
                    if (!valor) {
                        setBusca('');
                    }
                }}
            >
                <DialogContent className="gap-5 sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>Onde você quer ir?</DialogTitle>
                        <DialogDescription>
                            Encontre as telas disponíveis para o seu acesso.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="relative">
                        <Search className="absolute top-3 left-3 size-4 text-muted-foreground" />
                        <Input
                            aria-label="Nome da tela"
                            placeholder="Salão, cardápio, estoque…"
                            value={busca}
                            onChange={(event) => setBusca(event.target.value)}
                            className="h-11 pl-10"
                        />
                    </div>
                    <nav
                        aria-label="Resultados da busca"
                        className="grid max-h-[55dvh] gap-5 overflow-y-auto"
                    >
                        {grupos.map(
                            (grupo) =>
                                grupo.itens.length > 0 && (
                                    <div
                                        key={grupo.titulo}
                                        className="grid gap-1"
                                    >
                                        <p className="px-3 pb-1 text-xs font-medium text-muted-foreground">
                                            {grupo.titulo}
                                        </p>
                                        {grupo.itens.map((item) => (
                                            <Link
                                                key={item.title}
                                                href={item.href}
                                                onClick={() => {
                                                    setAberta(false);
                                                    setBusca('');
                                                }}
                                                className="group flex items-center gap-3 rounded-xl px-3 py-3 text-sm transition-colors hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                                            >
                                                {item.icon && (
                                                    <item.icon className="size-4 text-primary" />
                                                )}
                                                <span>{item.title}</span>
                                                <ArrowUpRight className="ml-auto size-4 text-muted-foreground" />
                                            </Link>
                                        ))}
                                    </div>
                                ),
                        )}
                        {grupos.every((grupo) => grupo.itens.length === 0) && (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Nenhuma tela encontrada. Tente outro nome.
                            </p>
                        )}
                    </nav>
                </DialogContent>
            </Dialog>
        </>
    );
}
