import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, ChefHat, UtensilsCrossed, Wallet } from 'lucide-react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;
    return (
        <div className="grid min-h-svh bg-background lg:grid-cols-[0.9fr_1.1fr]">
            <aside className="relative m-4 hidden flex-col justify-between overflow-hidden rounded-3xl bg-[#17372d] p-10 text-[#e1ece5] lg:flex xl:p-14">
                <div className="relative z-10 flex items-center gap-3">
                    <span className="rounded-xl bg-[#d7efcf] p-3 text-[#1c4430]">
                        <UtensilsCrossed className="size-5" />
                    </span>
                    <span className="text-base font-semibold">{name}</span>
                </div>
                <div className="relative z-10 grid gap-7 py-16">
                    <span className="w-fit rounded-full border border-white/20 px-3 py-1 text-xs tracking-wider uppercase">
                        Gestão do restaurante
                    </span>
                    <h2 className="max-w-md text-5xl leading-[1.12] font-medium tracking-tight xl:text-6xl">
                        Do primeiro pedido ao fechamento
                        <span className="text-[#d7efcf]">.</span>
                    </h2>
                    <p className="max-w-sm text-sm leading-7 text-[#bed2c4]">
                        Salão, produção e gestão conectados para acompanhar cada
                        etapa do atendimento.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {[
                            {
                                icone: UtensilsCrossed,
                                nome: 'Salão e comandas',
                            },
                            { icone: ChefHat, nome: 'Produção' },
                            { icone: Wallet, nome: 'Caixa e gestão' },
                        ].map((item) => (
                            <span
                                key={item.nome}
                                className="flex items-center gap-2 rounded-full border border-white/15 px-3 py-2 text-xs"
                            >
                                <item.icone className="size-3.5" />
                                {item.nome}
                            </span>
                        ))}
                    </div>
                </div>
                <div className="relative z-10 flex items-center justify-between border-t border-white/15 pt-5 text-xs text-[#bed2c4]">
                    <span>Sua operação, em um só lugar.</span>
                    <ArrowUpRight className="size-4" />
                </div>
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -right-44 -bottom-44 size-[32rem] rounded-full border border-white/8 p-14"
                >
                    <div className="size-full rounded-full border border-white/8 p-14">
                        <div className="size-full rounded-full border border-white/8" />
                    </div>
                </div>
            </aside>
            <div className="flex items-center justify-center px-6 py-12 sm:px-10">
                <div className="page-enter w-full max-w-sm">
                    <div className="flex flex-col gap-8">
                        <div className="flex flex-col items-start gap-4">
                            <Link
                                href={home()}
                                className="mb-3 flex items-center gap-3 font-medium lg:hidden"
                            >
                                <div className="flex size-10 items-center justify-center rounded-xl bg-primary text-primary-foreground">
                                    <UtensilsCrossed className="size-5" />
                                </div>
                                <span>{name}</span>
                            </Link>

                            <div className="space-y-3">
                                <h1 className="text-3xl font-semibold tracking-tight">
                                    {title}
                                </h1>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {description}
                                </p>
                            </div>
                        </div>
                        {children}
                    </div>
                </div>
            </div>
        </div>
    );
}
