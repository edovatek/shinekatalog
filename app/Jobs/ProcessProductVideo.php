<?php
namespace App\Jobs;

use App\Models\ProductVideo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class ProcessProductVideo implements ShouldQueue {
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels;
    public int $timeout=240;
    public int $tries=2;
    public function __construct(public int $videoId, public string $sourcePath) {}

    public function handle(): void {
        $video=ProductVideo::find($this->videoId);
        if(!$video||$video->source_path!==$this->sourcePath){Storage::disk('local')->delete($this->sourcePath);return;}
        $input=Storage::disk('local')->path($this->sourcePath);
        $output=tempnam(sys_get_temp_dir(),'shine-video-'); $poster=tempnam(sys_get_temp_dir(),'shine-poster-');
        try {
            $convert=new Process([config('shinekatalog.ffmpeg_binary','ffmpeg'),'-nostdin','-hide_banner','-loglevel','error','-y','-i',$input,'-map','0:v:0','-map','0:a:0?','-t','30','-vf','scale=1280:1280:force_original_aspect_ratio=decrease:force_divisible_by=2','-c:v','libx264','-preset','veryfast','-crf','27','-maxrate','1700k','-bufsize','3400k','-pix_fmt','yuv420p','-c:a','aac','-b:a','96k','-movflags','+faststart','-f','mp4',$output]);
            $convert->setTimeout(180)->run();
            if(!$convert->isSuccessful()||filesize($output)<1) throw new \RuntimeException('Video compression failed: '.substr($convert->getErrorOutput(),-1500));
            $frame=new Process([config('shinekatalog.ffmpeg_binary','ffmpeg'),'-nostdin','-hide_banner','-loglevel','error','-y','-i',$output,'-frames:v','1','-vf','scale=800:800:force_original_aspect_ratio=decrease','-f','image2','-vcodec','mjpeg',$poster]);
            $frame->setTimeout(30)->run();
            if(!$frame->isSuccessful()||filesize($poster)<1) throw new \RuntimeException('Video cover generation failed: '.substr($frame->getErrorOutput(),-1500));
            $video=ProductVideo::find($this->videoId);
            if(!$video||$video->source_path!==$this->sourcePath){Storage::disk('local')->delete($this->sourcePath);return;}
            $directory="stores/{$video->store_id}/{$video->product_id}/video";
            $path="$directory/{$video->id}-".bin2hex(random_bytes(8)).'.mp4';
            $posterPath="$directory/{$video->id}-".bin2hex(random_bytes(8)).'.jpg';
            $stream=fopen($output,'rb');$cover=fopen($poster,'rb');
            try {
                if(!Storage::disk($video->disk)->put($path,$stream,['ContentType'=>'video/mp4']))throw new \RuntimeException('Could not store compressed video.');
                if(!Storage::disk($video->disk)->put($posterPath,$cover,['ContentType'=>'image/jpeg'])){Storage::disk($video->disk)->delete($path);throw new \RuntimeException('Could not store video cover.');}
            } finally {if(is_resource($stream))fclose($stream);if(is_resource($cover))fclose($cover);}
            $old=array_filter([$video->path,$video->poster_path]);
            $saved=ProductVideo::whereKey($video->id)->where('source_path',$this->sourcePath)->update(['path'=>$path,'poster_path'=>$posterPath,'status'=>'ready','size_bytes'=>filesize($output),'source_path'=>null,'error'=>null]);
            if(!$saved){Storage::disk($video->disk)->delete([$path,$posterPath]);return;}
            Storage::disk($video->disk)->delete($old);
            Storage::disk('local')->delete($this->sourcePath);
        } finally {
            @unlink($output);@unlink($poster);
        }
    }
    public function failed(?\Throwable $exception): void {
        Log::error('Product video processing failed',['video_id'=>$this->videoId,'exception'=>$exception]);
        $message=strtolower($exception?->getMessage()??'');
        $publicError=match(true){
            str_contains($message,'ffmpeg')&&(str_contains($message,'not found')||str_contains($message,'not recognized')||str_contains($message,'failed to start')||str_contains($message,'no such file')||str_contains($message,'unable to launch'))=>'Video converter is missing on the server. Please contact ShineKatalog support.',
            str_contains($message,'unknown encoder')||str_contains($message,'libx264')=>'The server cannot encode H.264 video. Please contact ShineKatalog support.',
            str_contains($message,'timed out')=>'Video processing timed out. Please try a shorter clip.',
            str_contains($message,'store compressed')||str_contains($message,'store video cover')=>'The server could not save the converted video. Please contact ShineKatalog support.',
            str_contains($message,'cover generation')=>'The video cover could not be created. Try another clip or contact support.',
            default=>'Video processing failed on the server. Please contact ShineKatalog support.',
        };
        $video=ProductVideo::find($this->videoId);
        if($video&&$video->source_path===$this->sourcePath) $video->update(['status'=>'failed','error'=>$publicError,'source_path'=>null]);
        Storage::disk('local')->delete($this->sourcePath);
    }
}
