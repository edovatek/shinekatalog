<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class CheckProductVideo extends Command {
    protected $signature='media:video-check';
    protected $description='Check the video worker prerequisites and try a short H.264 conversion';

    public function handle(): int {
        $this->line('Queue connection: '.config('queue.default'));
        if(config('queue.default')==='sync')$this->warn('Set QUEUE_CONNECTION=database and start queue:work.');
        $this->line('Media disk: '.config('shinekatalog.media_disk','public'));
        $this->line('PHP upload_max_filesize: '.ini_get('upload_max_filesize'));
        $this->line('PHP post_max_size: '.ini_get('post_max_size'));
        foreach(['ffprobe'=>config('shinekatalog.ffprobe_binary','ffprobe'),'ffmpeg'=>config('shinekatalog.ffmpeg_binary','ffmpeg')] as $label=>$binary){
            try {$test=new Process([$binary,'-version']);$test->setTimeout(10)->run();if(!$test->isSuccessful())throw new \RuntimeException(trim($test->getErrorOutput()));$this->info("{$label}: available");}
            catch(\Throwable $error){$this->error("{$label}: unavailable to this PHP process ({$error->getMessage()})");return self::FAILURE;}
        }
        $result=tempnam(sys_get_temp_dir(),'shine-video-check-');
        try {
            $check=new Process([config('shinekatalog.ffmpeg_binary','ffmpeg'),'-nostdin','-hide_banner','-loglevel','error','-y','-f','lavfi','-i','color=c=blue:s=607x1080:r=15','-t','1','-vf','scale=1280:1280:force_original_aspect_ratio=decrease:force_divisible_by=2','-c:v','libx264','-pix_fmt','yuv420p','-an','-f','mp4',$result]);
            $check->setTimeout(20)->run();
            if(!$check->isSuccessful()||filesize($result)<1){$this->error('H.264 conversion failed: '.substr($check->getErrorOutput(),-1000));return self::FAILURE;}
            $this->info('H.264 conversion: successful');
            $disk=config('shinekatalog.media_disk','public');$path='media-healthchecks/'.bin2hex(random_bytes(8)).'.txt';
            try {if(!Storage::disk($disk)->put($path,'video-check'))throw new \RuntimeException('Write failed');$this->info('Media disk write: successful');}
            catch(\Throwable $error){$this->error("Media disk write failed: {$error->getMessage()}");return self::FAILURE;}
            finally {Storage::disk($disk)->delete($path);}
            return self::SUCCESS;
        } finally {@unlink($result);}
    }
}
