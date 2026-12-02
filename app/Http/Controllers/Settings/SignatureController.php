<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A person's own signature, used on documents they approve. It is stored on
 * private storage and only its owner can see it here. A replaced signature
 * file is kept, so documents already signed keep the signature they were
 * signed with.
 */
class SignatureController extends Controller
{
    public const DISK = 'local';

    public function show(Request $request): Response
    {
        $path = $request->user()->signature_path;
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);

        return Storage::disk(self::DISK)->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'signature' => ['required', 'file', 'mimes:png,jpg,jpeg', 'mimetypes:image/png,image/jpeg', 'max:1024', 'dimensions:min_width=80,min_height=30,max_width=3000,max_height=3000'],
        ]);
        $user = $request->user();
        $file = $request->file('signature');
        $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
        $path = $file->storeAs('signatures/'.$user->id, Str::uuid().'.'.$extension, self::DISK);

        $user->forceFill(['signature_path' => $path, 'signature_updated_at' => now()])->save();

        return back()->with('success', __('Signature saved. It will appear on documents you approve from now on.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['signature_path' => null, 'signature_updated_at' => now()])->save();

        return back()->with('success', __('Signature removed. Documents you approve from now on show your name only.'));
    }
}
