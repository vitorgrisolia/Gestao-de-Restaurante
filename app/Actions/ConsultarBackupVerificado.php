<?php

namespace App\Actions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PDO;
use Throwable;

class ConsultarBackupVerificado
{
    public function handle(bool $usarCache = false): ?string
    {
        foreach (collect(File::glob(storage_path('app/private/backups/*.sqlite')))->sortDesc() as $arquivo) {
            try {
                if (! is_file($arquivo.'.json')) {
                    continue;
                }
                $metadados = json_decode(File::get($arquivo.'.json'), true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($metadados) || ! is_string($metadados['sha256'] ?? null)) {
                    continue;
                }
                clearstatcache(true, $arquivo);
                $chave = 'backup-validado:'.hash('sha256', $arquivo.'|'.filesize($arquivo).'|'.filemtime($arquivo).'|'.filectime($arquivo).'|'.$metadados['sha256']);
                $valido = $usarCache
                    ? Cache::store('file')->remember($chave, 300, fn (): bool => $this->verificarArquivo($arquivo, $metadados['sha256']))
                    : $this->verificarArquivo($arquivo, $metadados['sha256']);
                if ($valido) {
                    return $arquivo;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    protected function verificarArquivo(string $arquivo, string $checksumEsperado): bool
    {
        $checksum = hash_file('sha256', $arquivo);
        if (! is_string($checksum) || ! hash_equals($checksumEsperado, $checksum)) {
            return false;
        }
        $conexao = new PDO('sqlite:'.$arquivo, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $resultado = $conexao->query('PRAGMA integrity_check');

        return $resultado !== false && $resultado->fetchColumn() === 'ok';
    }
}
