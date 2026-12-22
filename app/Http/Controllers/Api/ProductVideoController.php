<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessProductVideo;
use App\Services\StoreAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class ProductVideoController extends Controller {
    public function __construct(private StoreAccess $access) {}
    public function store(Request $request,int $store,int $product) {
        $owned=$this->access->find($request->user(),$store);
        abort_unless($owned->plan==='starter',403,'Product video requires an active Starter plan.');
        abort_if(config('queue.default')==='sync',503,'Configure a background queue worker before enabling video uploads.');
        $item=$owned->products()->findOrFail($product); abort_if($item->plan_locked,403);
        $data=$request->validate(['file'=>['required','file','mimes:mp4,mov,webm','max:30720']]);
        $probe=new Process([config('shinekatalog.ffprobe_binary','ffprobe'),'-v','error','-select_streams','v:0','-show_entries','stream=width,height:format=duration','-of','json',$data['file']->getRealPath()]);
        try { $probe->setTimeout(15)->run(); } catch(\Throwable $e) { abort(503,'FFprobe is required for video uploads.'); }
        // Windows starts a shell even when the program is missing, so run() does not throw there.
        $missing=!$probe->isSuccessful()&&($probe->getExitCode()===127||preg_match('/not recognized|cannot find the path|command not found/i',$probe->getErrorOutput()));
        abort_if($missing,503,'Video uploads are not set up on this server yet: FFmpeg is missing. Your video file is fine.');
        $info=json_decode($probe->getOutput(),true);
        $duration=(float)($info['format']['duration']??0);
        $width=(int)($info['streams'][0]['width']??0); $height=(int)($info['streams'][0]['height']??0);
        abort_unless($probe->isSuccessful()&&$duration>0&&$duration<=30&&$width>0&&$height>0&&$width<3841&&$height<3841,422,'Use a playable video up to 30 seconds and 3840 pixels per side.');
        $source="pending-product-videos/{$owned->id}/".Str::uuid().'.'.strtolower($data['file']->extension());
        abort_unless(Storage::disk('local')->putFileAs(dirname($source),$data['file'],basename($source)),500,'Could not stage the video upload.');
        $video=$item->video()->firstOrNew([]);
        $previousSource=$video->source_path;
        $video->fill(['store_id'=>$owned->id,'disk'=>config('shinekatalog.media_disk','public'),'source_path'=>$source,'status'=>'processing','duration_seconds'=>(int)ceil($duration),'error'=>null]);
        $video->save();
        if($previousSource&&$previousSource!==$source) Storage::disk('local')->delete($previousSource);
        ProcessProductVideo::dispatch($video->id,$source);
        return response()->json($video->fresh(),202);
    }
    public function destroy(Request $request,int $store,int $product) {
        $owned=$this->access->find($request->user(),$store);
        $video=$owned->products()->findOrFail($product)->video;
        if($video){if($video->source_path)Storage::disk('local')->delete($video->source_path);Storage::disk($video->disk)->delete(array_filter([$video->path,$video->poster_path]));$video->delete();}
        return response()->noContent();
    }
}
