<?php

namespace App\Console\Commands;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\PapelUsuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CriarProprietario extends Command
{
    use PasswordValidationRules;

    protected $signature = 'usuario:criar-proprietario';

    protected $description = 'Cria o primeiro proprietário sem carregar dados de demonstração';

    public function handle(): int
    {
        if (User::query()->where('papel', PapelUsuario::Proprietario)->exists()) {
            $this->error('Já existe um proprietário. Use o cadastro de usuários do sistema.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Execute este comando em um terminal interativo para informar a senha com segurança.');

            return self::FAILURE;
        }

        $nome = $this->ask('Nome do proprietário');
        $email = $this->ask('E-mail do proprietário');
        $dados = [
            'name' => $nome,
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'password' => $this->secret('Senha (mínimo de 12 caracteres)', false),
            'password_confirmation' => $this->secret('Confirme a senha', false),
        ];
        $validacao = Validator::make($dados, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => [...$this->passwordRules(), 'min:12'],
        ]);

        if ($validacao->fails()) {
            $this->error('Confira nome, e-mail único e senha de pelo menos 12 caracteres com confirmação.');

            return self::FAILURE;
        }

        $validados = $validacao->validated();
        DB::transaction(function () use ($validados): void {
            $usuario = User::create([
                'name' => $validados['name'],
                'email' => $validados['email'],
                'password' => $validados['password'],
                'papel' => PapelUsuario::Proprietario,
            ]);
            $usuario->forceFill(['email_verified_at' => now()])->save();
        });

        $this->info('Proprietário criado. Entre no sistema para cadastrar a equipe e o cardápio.');

        return self::SUCCESS;
    }
}
