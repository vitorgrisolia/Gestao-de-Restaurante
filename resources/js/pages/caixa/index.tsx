import { Form, Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/input-error';
import { store, update, index } from '@/routes/caixas';
import { formatarCentavos } from '@/lib/formatters';
type Caixa = {
    id: number;
    valor_abertura_centavos: number;
    aberto_em: string;
    aberto_por: { name: string };
    movimentos: {
        id: number;
        tipo: string;
        descricao: string;
        valor_centavos: number;
        registrado_em: string;
    }[];
};
type ResumoCaixa = {
    saldo_dinheiro_centavos: number;
    liquido_por_forma: Record<string, number>;
};

const formas = {
    dinheiro: 'Dinheiro',
    pix: 'PIX',
    cartao_debito: 'Cartão de débito',
    cartao_credito: 'Cartão de crédito',
};

export default function CaixaIndex({
    caixa,
    resumo,
}: {
    caixa: Caixa | null;
    resumo: ResumoCaixa | null;
}) {
    return (
        <>
            <Head title="Caixa" />
            <div className="page-enter grid gap-6 p-4 pb-24 md:p-7 md:pb-24">
                <h1 className="text-3xl font-semibold">Caixa</h1>
                {!caixa ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>Abrir caixa</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form {...store.form()} className="flex gap-2">
                                <Input
                                    name="valor_abertura"
                                    type="number"
                                    step="0.01"
                                    placeholder="Valor inicial"
                                    required
                                />
                                <Button>Abrir</Button>
                            </Form>
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Caixa aberto por {caixa.aberto_por.name}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-3">
                                <p>
                                    Fundo inicial:{' '}
                                    {formatarCentavos(
                                        caixa.valor_abertura_centavos,
                                    )}
                                </p>
                                {resumo && (
                                    <div className="grid gap-2">
                                        {Object.entries(
                                            resumo.liquido_por_forma,
                                        ).map(([forma, valor]) => (
                                            <p key={forma}>
                                                {formas[
                                                    forma as keyof typeof formas
                                                ] ?? forma}{' '}
                                                líquido:{' '}
                                                {formatarCentavos(valor)}
                                            </p>
                                        ))}
                                        <p className="font-semibold">
                                            Dinheiro esperado na gaveta:{' '}
                                            {formatarCentavos(
                                                resumo.saldo_dinheiro_centavos,
                                            )}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            O dinheiro esperado inclui o fundo
                                            inicial, as entradas em dinheiro e
                                            os estornos em dinheiro. Não inclua
                                            cartão ou PIX na contagem.
                                        </p>
                                    </div>
                                )}
                                <Form
                                    {...update.form(caixa.id)}
                                    className="grid gap-2"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <Label htmlFor="dinheiro-contado">
                                                Dinheiro contado na gaveta (R$)
                                            </Label>
                                            <Input
                                                id="dinheiro-contado"
                                                name="valor_informado"
                                                type="number"
                                                step="0.01"
                                                placeholder="Somente dinheiro físico"
                                                min="0"
                                                max="999999.99"
                                                required
                                            />
                                            {Object.entries(errors).map(
                                                ([campo, mensagem]) => (
                                                    <InputError
                                                        key={campo}
                                                        message={mensagem}
                                                    />
                                                ),
                                            )}
                                            <Button disabled={processing}>
                                                Fechar e conferir
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader>
                                <CardTitle>Movimentos</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                {caixa.movimentos.map((m) => (
                                    <div
                                        key={m.id}
                                        className="flex justify-between border-b py-2"
                                    >
                                        <span>{m.descricao}</span>
                                        <strong>
                                            {formatarCentavos(m.valor_centavos)}
                                        </strong>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}
CaixaIndex.layout = { breadcrumbs: [{ title: 'Caixa', href: index() }] };
