<?php
namespace App\Console\Commands;
use App\Models\Store;
use App\Services\StoreBackupService;
use Illuminate\Console\Command;

class BackupStores extends Command {
    protected $signature='stores:backup';
    protected $description='Create isolated, versioned backups for every store';
    public function handle(StoreBackupService $service): int {
        $failed=0; Store::chunkById(100,function($stores)use($service,&$failed){foreach($stores as $store){try{$service->create($store);}catch(\Throwable $e){$failed++;report($e);$this->error("Backup failed for store {$store->id}");}}});
        $purged=$service->purgeExpired(); $this->info("Store backups completed; {$failed} failed; {$purged} expired backups removed."); return $failed?self::FAILURE:self::SUCCESS;
    }
}
