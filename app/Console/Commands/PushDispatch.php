<?php
namespace App\Console\Commands;
use App\Services\PushDispatcher;
use Illuminate\Console\Command;
class PushDispatch extends Command {
    protected $signature='bovi:push-dispatch';protected $description='Procesar un lote idempotente de recordatorios Web Push';
    public function handle(PushDispatcher $dispatcher):int{$this->line(json_encode($dispatcher->run(),JSON_UNESCAPED_UNICODE));return self::SUCCESS;}
}
