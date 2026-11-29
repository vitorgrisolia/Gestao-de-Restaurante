<?php

namespace App\Http\Requests;

use App\PapelUsuario;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConsultarAssistenteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->papel === PapelUsuario::Proprietario;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'pergunta' => ['required', 'string', 'max:2000'],
            'inicio' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fim' => ['required', 'date_format:Y-m-d', 'after_or_equal:inicio', 'before_or_equal:today'],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->date('inicio')->diffInDays($this->date('fim')) > 92) {
                $validator->errors()->add('fim', 'Consulte um período de até 93 dias.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pergunta.required' => 'Escreva uma pergunta sobre a gestão do restaurante.',
            'pergunta.max' => 'A pergunta deve ter até 2.000 caracteres.',
            'inicio.date_format' => 'Informe a data inicial no formato ano-mês-dia.',
            'fim.date_format' => 'Informe a data final no formato ano-mês-dia.',
            'fim.after_or_equal' => 'A data final deve ser igual ou posterior à inicial.',
            'inicio.before_or_equal' => 'A data inicial não pode estar no futuro.',
            'fim.before_or_equal' => 'A data final não pode estar no futuro.',
        ];
    }
}
