<?php

use App\Models\ArsipAsli;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::redirect('/', '/admin/login');

Route::get('/admin/archives/{archive}/preview', function (Request $request, ArsipAsli $archive) {
    abort_unless($request->user(), 401);
    Gate::authorize('update', $archive);

    $disk = Storage::disk('local');

    abort_unless($disk->exists($archive->file_path), 404, 'Berkas arsip tidak ditemukan.');

    if ($archive->mime_type === 'application/pdf') {
        $response = response()->file($disk->path($archive->file_path), [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    return $disk->download(
        $archive->file_path,
        $archive->file_name_original,
        ['Content-Type' => $archive->mime_type],
    );
})->name('archives.preview');
