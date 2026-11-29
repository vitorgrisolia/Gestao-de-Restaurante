<?php

namespace App\Http\Requests;

use App\Models\Inventario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConcluirInventarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->papel->podeOperarEstoque() ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $inventario = $this->route('inventario');

        return [
            'contagem_referente_inicio' => ['required', 'accepted'],
            'itens' => ['required', 'array', 'min:1'],
            'itens.*.id' => ['required', 'distinct', Rule::exists('inventario_itens', 'id')->where('inventario_id', $inventario instanceof Inventario ? $inventario->id : null)],
            'itens.*.quantidade_contada' => ['required', 'numeric', 'min:0', 'max:999999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'contagem_referente_inicio.required' => 'Confirme que as quantidades representam a referência inicial, considerando os movimentos posteriores.',
            'contagem_referente_inicio.accepted' => 'Confirme que as quantidades representam a referência inicial, considerando os movimentos posteriores.',
        ];
    }
}
