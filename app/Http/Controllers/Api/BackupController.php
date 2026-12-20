<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\StoreBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Services\StoreAccess;

class BackupController extends Controller {
    public function __construct(private StoreAccess $access) {}
    public function index(Request $request,int $store){ return $this->access->find($request->user(),$store)->backups()->latest()->get(); }
    public function create(Request $request,int $store,StoreBackupService $service){ $owned=$this->access->find($request->user(),$store); return response()->json($service->create($owned,$request->user()->id),201); }
    public function download(Request $request,int $store,int $backup){ $owned=$this->access->find($request->user(),$store); $item=$owned->backups()->where('status','ready')->findOrFail($backup); abort_unless(Storage::disk($item->disk)->exists($item->path),404); return Storage::disk($item->disk)->download($item->path,basename($item->path)); }
}
