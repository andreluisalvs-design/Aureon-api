<?php

namespace App\Relatorios;

use Illuminate\Support\Facades\File;

/**
 * Pasta de trabalho das exportações (PDF e Excel), dentro de storage.
 *
 * Não usa sys_get_temp_dir(): no `php artisan serve` do Windows as variáveis
 * TEMP/TMP não chegam ao servidor e a pasta temporária vira C:\Windows, sem
 * permissão de gravação, o que derrubava toda exportação com erro 500.
 */
final class PastaTemporaria
{
    /** Arquivos mais antigos que isto já foram baixados e podem ser apagados. */
    private const VALIDADE_SEGUNDOS = 3600;

    public static function caminho(): string
    {
        $pasta = storage_path('app'.DIRECTORY_SEPARATOR.'tmp');
        File::ensureDirectoryExists($pasta);
        self::limpar($pasta);

        return $pasta;
    }

    /**
     * Remove sobras antigas: no Windows o arquivo enviado nem sempre pode ser
     * apagado logo após o download, e a pasta cresceria sem limite.
     */
    private static function limpar(string $pasta): void
    {
        $limite = time() - self::VALIDADE_SEGUNDOS;

        foreach (File::files($pasta) as $arquivo) {
            if ($arquivo->getMTime() < $limite) {
                @unlink($arquivo->getPathname());
            }
        }
    }
}
