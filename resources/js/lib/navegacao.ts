import {
    ChefHat,
    CreditCard,
    LayoutDashboard,
    ListPlus,
    PackageSearch,
    UserRoundCog,
    Utensils,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as caixas } from '@/routes/caixas';
import { index as cardapio } from '@/routes/cardapio';
import { index as estoque } from '@/routes/estoque';
import { index as producao } from '@/routes/producao';
import { index as salao } from '@/routes/salao';
import { index as setoresProducao } from '@/routes/setores-producao';
import { index as usuarios } from '@/routes/usuarios';
import type { NavItem, User } from '@/types';

export function gruposNavegacao(
    papel: User['papel'],
): { titulo: string; itens: NavItem[] }[] {
    const operacao: NavItem[] = [
        { title: 'Visão geral', href: dashboard(), icon: LayoutDashboard },
        { title: 'Salão e mesas', href: salao(), icon: Utensils },
    ];
    const gestao: NavItem[] = [];

    if (['proprietario', 'gerente', 'cozinha'].includes(papel)) {
        operacao.push({
            title: 'Painel de produção',
            href: producao(),
            icon: ChefHat,
        });
    }
    if (['proprietario', 'gerente', 'caixa'].includes(papel)) {
        operacao.push({ title: 'Caixa', href: caixas(), icon: CreditCard });
    }
    if (['proprietario', 'gerente', 'estoque'].includes(papel)) {
        gestao.push({
            title: 'Estoque e gestão',
            href: estoque(),
            icon: PackageSearch,
        });
    }
    if (papel === 'proprietario') {
        gestao.push(
            { title: 'Cadastro do cardápio', href: cardapio(), icon: ListPlus },
            {
                title: 'Setores de produção',
                href: setoresProducao(),
                icon: ChefHat,
            },
            {
                title: 'Cadastro de usuários',
                href: usuarios(),
                icon: UserRoundCog,
            },
        );
    }

    return [
        { titulo: 'Operação', itens: operacao },
        { titulo: 'Administração', itens: gestao },
    ].filter((grupo) => grupo.itens.length > 0);
}

export function normalizarBusca(texto: string): string {
    return texto
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase('pt-BR')
        .trim();
}
