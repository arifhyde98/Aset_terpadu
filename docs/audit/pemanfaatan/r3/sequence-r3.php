<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.connections.mysql.unix_socket') !== dirname(__DIR__).'/mysql.sock') exit(1);
$service = app(App\Services\Pemanfaatan\PemanfaatanService::class);
for ($i=0; $i<20; $i++){
 try { echo $service->generateKode(App\Enums\Pemanfaatan\BentukPemanfaatan::KSP)."\n"; }
 catch (Throwable $e) {echo "ERROR ".$e->getCode()." ".substr($e->getMessage(),0,90)."\n";}
}
