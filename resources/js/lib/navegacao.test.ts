import { describe, expect, it } from 'vitest';
import { gruposNavegacao, normalizarBusca } from './navegacao';
import type { User } from '@/types';

describe('Navegação por papel', () => {
    it.each<User['papel']>([
        'gerente',
        'caixa',
        'cozinha',
        'estoque',
        'atendente',
    ])('não oferece cadastros de proprietário ao papel %s', (papel) => {
        const titulos = gruposNavegacao(papel).flatMap((grupo) =>
            grupo.itens.map((item) => item.title),
        );
        expect(titulos).not.toContain('Cadastro do cardápio');
        expect(titulos).not.toContain('Cadastro de usuários');
        expect(titulos).not.toContain('Setores de produção');
    });

    it('oferece todos os cadastros ao proprietário', () => {
        const titulos = gruposNavegacao('proprietario').flatMap((grupo) =>
            grupo.itens.map((item) => item.title),
        );
        expect(titulos).toContain('Cadastro do cardápio');
        expect(titulos).toContain('Cadastro de usuários');
        expect(titulos).toContain('Setores de produção');
    });

    it('restringe as áreas financeiras e de estoque para o atendente', () => {
        const titulos = gruposNavegacao('atendente').flatMap((grupo) =>
            grupo.itens.map((item) => item.title),
        );
        expect(titulos).toEqual(['Visão geral', 'Salão e mesas']);
    });

    it('permite pesquisar nomes sem acentos ou diferenças de maiúsculas', () => {
        expect(normalizarBusca('  CARDÁPIO  ')).toBe('cardapio');
        expect(normalizarBusca('Visão Geral')).toContain('visao');
    });
});
