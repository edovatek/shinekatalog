<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\StoreAccess;
use App\Services\ImageOptimizer;

class MediaController extends Controller
{
    public function __construct(private StoreAccess $access, private ImageOptimizer $images) {}
    public function store(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:6144', 'dimensions:max_width=6000,max_height=6000'],
            'kind' => ['required', 'in:product,logo,hero'],
            'fit' => ['sometimes','in:cover,contain'],
            'focal_x' => ['sometimes','numeric','between:0,100'],
            'focal_y' => ['sometimes','numeric','between:0,100'],
            'zoom' => ['sometimes','numeric','between:1,2'],
        ]);

        $disk = config('shinekatalog.media_disk', 'public');
        $directory = "stores/{$owned->owner_id}/{$owned->id}/{$data['kind']}";
        return response()->json($this->images->store($data['file'], $disk, $directory, $data['kind'],collect($data)->only(['fit','focal_x','focal_y','zoom'])->all()), 201);
    }
}
