<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        DB::table('legal_documents')->where('slug','image-standards')->update(['is_active'=>false,'updated_at'=>now()]);
        DB::table('legal_documents')->insert([
            'slug'=>'image-standards','title'=>'Product Image Standards','version'=>'2026-09-28.2',
            'summary'=>'Clear photos with automatic fitting and optimization',
            'content'=>"Upload only images you own or are authorized to use, including any depicted people or brands. Keep product colors and claims accurate. Use soft daylight, a plain background and leave room around the product for different screen sizes. A clear 1600 × 1600 pixel image is recommended, but smaller readable photos are accepted and may appear soft on large screens.\n\nJPG, PNG and WebP images up to 6 MB are accepted. Preview the card before saving. Fill Card may crop the image edges; Show Whole Product retains the entire image and may leave space beside it. ShineKatalog may rotate, resize, reposition and re-encode uploads and remove embedded location metadata. Corrupted, unsafe, unlawful, infringing or deceptive images may be rejected or removed.",
            'effective_at'=>now(),'is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }
    public function down(): void {
        DB::table('legal_documents')->where('slug','image-standards')->where('version','2026-09-28.2')->delete();
        DB::table('legal_documents')->where('slug','image-standards')->where('version','2026-09-28')->update(['is_active'=>true,'updated_at'=>now()]);
    }
};
