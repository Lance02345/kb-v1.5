<?php

namespace App\Http\Controllers;

use App\Support\OptimizedImageStore;
use Illuminate\Support\Facades\Storage;

/**
 * Small photo for link previews. WhatsApp often skips images over a few hundred KB.
 */
class SharePreviewController extends Controller
{
    public function __invoke(string $directory, string $file, OptimizedImageStore $images)
    {
        $original = $directory . '/' . $file;
        abort_unless(Storage::disk('public')->exists($original), 404);

        $preview = $images->sharePreview($original);
        if ($preview === null) {
            return redirect(asset('storage/' . $directory . '/' . rawurlencode($file)));
        }

        return response()->file(Storage::disk('public')->path($preview), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }
}
