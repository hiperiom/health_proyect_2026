<?php

namespace App\Console\Commands;

use App\Contracts\Icd11SearchServiceInterface;
use Illuminate\Console\Command;
use Throwable;

class ImportIcd11Command extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'icd11:import {file : Ruta al archivo oficial OMS CIE-11 MMS en formato TSV o CSV}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Importa un archivo oficial OMS CIE-11 (MMS TSV/CSV) al catálogo local de PostgreSQL';

    public function __construct(
        private readonly Icd11SearchServiceInterface $icd11Service,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $file = (string) $this->argument('file');

        $this->info('Iniciando importación oficial CIE-11 desde: '.$file);

        try {
            $summary = $this->icd11Service->importFromFile($file);
        } catch (Throwable $exception) {
            $this->error('Error al importar el catálogo CIE-11: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Códigos procesados', 'Filas omitidas', 'Total en catálogo local'],
            [[$summary['imported'], $summary['skipped'], $summary['total']]]
        );

        $this->info('Importación CIE-11 completada exitosamente.');

        return self::SUCCESS;
    }
}
