<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ProcessScheduledReports extends Command
{
    protected $signature = 'reports:process {--force : Daha önce gönderilmiş olsa bile tekrar çalıştır}';
    protected $description = 'Geriye dönük uyumluluk komutu: doğrudan reports:send daily motorunu çalıştırır.';

    public function handle(): int
    {
        return $this->call('reports:send', [
            'frequency' => 'daily',
            '--force'   => (bool) $this->option('force'),
        ]);
    }
}
