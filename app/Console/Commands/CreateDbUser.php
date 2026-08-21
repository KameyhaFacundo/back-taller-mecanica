<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CreateDbUser extends Command
{
    protected $signature = 'app:create-db-user';

    protected $description = 'Crea el usuario de aplicación en MySQL y le otorga privilegios sobre la base actual';

    public function handle(): int
    {
        $username = 'user@gmail.com';
        $password = $this->secret("Password para '{$username}'");

        if (! $password) {
            $this->error('No se creó ningún usuario: hace falta una contraseña, no se usa un valor por defecto.');

            return self::FAILURE;
        }

        $database = DB::getDatabaseName();

        DB::statement("CREATE USER IF NOT EXISTS '{$username}'@'%' IDENTIFIED BY '{$password}'");
        DB::statement("GRANT ALL PRIVILEGES ON `{$database}`.* TO '{$username}'@'%'");
        DB::statement('FLUSH PRIVILEGES');

        $this->info("Usuario '{$username}' creado con privilegios sobre '{$database}'.");

        return self::SUCCESS;
    }
}
