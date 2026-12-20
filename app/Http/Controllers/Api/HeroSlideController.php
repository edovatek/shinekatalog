<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ImageOptimizer;
use App\Services\StoreAccess;
use Illuminate\Http\Request;

class HeroSlideController extends Controller
{
    public function __construct(private StoreAccess $access, private ImageOptimizer $images) {}

    public function store(Request $request, int $store)
    {
        $owned = $this->access->find($request->user(), $store);
        $data = $this->validated($request);
        $data['position'] = $owned->heroSlides()->count();
        return response()->json($owned->heroSlides()->create($data), 201);
    }

    public function update(Request $request, int $store, int $slide)
    {
        $owned = $this->access->find($request->user(), $store);
        $item = $owned->heroSlides()->findOrFail($slide);
        $data = $this->validated($request);
        $old = $item->image_path;
        $item->update($data);
        if ($old && $old !== $item->image_path) $this->images->deleteManagedReference($old);
        return $item->fresh();
    }

    public function destroy(Request $request, int $store, int $slide)
    {
        $owned = $this->access->find($request->user(), $store);
        abort_if($owned->heroSlides()->count() <= 1, 422, 'Keep at least one carousel slide.');
        $item = $owned->heroSlides()->findOrFail($slide);
        $old = $item->image_path;
        $item->delete();
        $this->images->deleteManagedReference($old);
        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'eyebrow' => ['nullable','string','max:100'],
            'title' => ['required','string','max:180'],
            'copy' => ['nullable','string','max:1000'],
            'button_label' => ['required','string','max:60'],
            'image_path' => ['required','url','max:2048'],
        ]);
    }
}
