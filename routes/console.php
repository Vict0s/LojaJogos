<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Command\Command;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('db:copy-pg-to-aiven', function () {
    if (config('database.default') !== 'pgsql') {
        $this->error('A base principal tem de continuar em PostgreSQL durante a cópia.');
        return Command::FAILURE;
    }

    $migrationExit = Artisan::call('migrate', ['--database' => 'mysql', '--force' => true]);
    $this->output->write(Artisan::output());
    if ($migrationExit !== Command::SUCCESS) {
        $this->error('Não foi possível preparar o esquema MySQL no Aiven.');
        return Command::FAILURE;
    }

    $source = DB::connection('pgsql');
    $target = DB::connection('mysql');
    $tables = [
        'users',
        'categories',
        'games',
        'game_user_favorites',
        'purchases',
        'purchase_items',
    ];

    foreach ($tables as $table) {
        $sourceSchema = $source->getSchemaBuilder();
        $targetSchema = $target->getSchemaBuilder();
        $columns = $sourceSchema->getColumnListing($table);
        $targetColumns = $targetSchema->getColumnListing($table);

        if (array_diff($columns, $targetColumns) !== []) {
            $this->error("As colunas de {$table} não coincidem; a cópia foi interrompida.");
            return Command::FAILURE;
        }

        $sourceCount = $source->table($table)->count();
        $source->table($table)->orderBy('id')->chunk(500, function ($rows) use ($target, $table, $columns) {
            if ($rows->isEmpty()) {
                return;
            }

            $target->table($table)->upsert(
                $rows->map(fn ($row) => (array) $row)->all(),
                ['id'],
                array_values(array_diff($columns, ['id'])),
            );
        });

        $targetCount = $target->table($table)->count();
        $this->line("{$table}: origem={$sourceCount}, Aiven={$targetCount}");

        if ($sourceCount !== $targetCount) {
            $this->error("A contagem de {$table} não coincide; PostgreSQL continua a ser a base ativa.");
            return Command::FAILURE;
        }
    }

    $this->info('Cópia concluída. PostgreSQL continua a ser a base ativa.');
    return Command::SUCCESS;
})->purpose('Copia dados duradouros do PostgreSQL para o Aiven MySQL');
