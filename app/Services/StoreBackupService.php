<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreBackup;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class StoreBackupService
{
    public function create(Store $store, ?int $createdBy = null): StoreBackup
    {
        $store->load(['owner:id,name,email','categories','products.category','products.images','products.video','products.variations','heroSlides','settings','subscription']);
        $stamp = now()->format('Ymd-His');
        $relative = "store-backups/{$store->owner_id}/{$store->id}/{$stamp}-{$store->slug}.zip";
        $absolute = storage_path('app/private/'.$relative);
        if (!is_dir(dirname($absolute)) && !mkdir(dirname($absolute), 0750, true) && !is_dir(dirname($absolute))) throw new RuntimeException('Unable to create backup directory.');

        $payload = ['schema_version'=>'1.0','created_at'=>now()->toIso8601String(),'store'=>$store->toArray()];
        $json = json_encode($payload, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $manifest = json_encode(['schema_version'=>'1.0','store_id'=>$store->id,'slug'=>$store->slug,'owner_id'=>$store->owner_id,'created_at'=>$payload['created_at'],'files'=>['store.json','index.html','RESTORE.md']], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
        $zip = new ZipArchive();
        if ($zip->open($absolute, ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Unable to open backup archive.');
        $zip->addFromString('manifest.json',$manifest);
        $zip->addFromString('store.json',$json);
        $zip->addFromString('index.html',$this->staticStorefront($store));
        $zip->addFromString('RESTORE.md',"# ShineKatalog store backup\n\nThis archive contains a versioned JSON snapshot and a standalone storefront preview. Restore through the ShineKatalog administrative restore workflow. Verify manifest ownership and checksum before importing. Never import a backup into a different owner without explicit administrative approval.\n");
        $zip->close();

        return $store->backups()->create(['created_by'=>$createdBy,'disk'=>'local','path'=>$relative,'checksum'=>hash_file('sha256',$absolute),'size_bytes'=>filesize($absolute),'schema_version'=>'1.0','status'=>'ready','expires_at'=>now()->addDays(30)]);
    }

    public function purgeExpired(): int
    {
        $count=0;
        StoreBackup::where('expires_at','<',now())->each(function(StoreBackup $backup) use (&$count){ Storage::disk($backup->disk)->delete($backup->path); $backup->delete(); $count++; });
        return $count;
    }

    private function staticStorefront(Store $store): string
    {
        $e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
        $products=$store->products->map(function($p)use($e){$img=$p->images->first()?->path;return '<article>'.($img?'<img src="'.$e($img).'" alt="'.$e($p->name).'">':'').'<small>'.$e($p->category->name).'</small><h2>'.$e($p->name).'</h2><p>'.$e($p->description).'</p><strong>From ₱'.$e(number_format((float)$p->price,2)).'</strong></article>'; })->implode('');
        return '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($store->name).'</title><style>body{margin:0;font:16px Arial;color:#17131f}header{padding:48px 6vw;background:#17131f;color:#fff}main{padding:48px 6vw;display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:24px}article{border:1px solid #ddd;border-radius:16px;padding:16px}img{width:100%;height:240px;object-fit:cover;border-radius:12px}small{color:#6d28d9}h1{font:42px Georgia}h2{font:24px Georgia}p{color:#625b69;line-height:1.6}</style><header><h1>'.$e($store->name).'</h1><p>Storefront backup snapshot</p></header><main>'.$products.'</main></html>';
    }
}
