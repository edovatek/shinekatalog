<?php
namespace App\Console\Commands;

use App\Models\ProductVideo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeStaleProductVideos extends Command {
    protected $signature='media:purge-stale-videos';
    protected $description='Remove product videos left in processing for over one day';
    public function handle(): int {
        $count=0;
        ProductVideo::where('status','processing')->where('updated_at','<',now()->subDay())->chunkById(100,function($items)use(&$count){
            foreach($items as $item){if($item->source_path)Storage::disk('local')->delete($item->source_path);$item->update(['status'=>'failed','source_path'=>null,'error'=>'Processing timed out. Upload another clip.']);$count++;}
        });
        $this->info("Marked {$count} stale videos as failed.");
        return self::SUCCESS;
    }
}
