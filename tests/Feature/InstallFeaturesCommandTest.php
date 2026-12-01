<?php

namespace Tests\Feature;

use Tests\TestCase;

class InstallFeaturesCommandTest extends TestCase
{
    public function test_rejeita_respostas_que_nao_sejam_texto_json(): void
    {
        $this->artisan('install:features', ['--answers' => ['features' => []]])
            ->expectsOutput('Informe as respostas como texto JSON.')
            ->assertFailed();
    }

    public function test_adiamento_dos_hooks_nao_executa_instalacao_interativa(): void
    {
        $valorAnterior = $_ENV['LARAVEL_INSTALLER_DEFER_HOOKS'] ?? null;
        $_ENV['LARAVEL_INSTALLER_DEFER_HOOKS'] = '1';

        try {
            $this->artisan('install:features')->assertSuccessful();
        } finally {
            if ($valorAnterior === null) {
                unset($_ENV['LARAVEL_INSTALLER_DEFER_HOOKS']);
            } else {
                $_ENV['LARAVEL_INSTALLER_DEFER_HOOKS'] = $valorAnterior;
            }
        }
    }
}
