<?php

namespace App\Shell\Controllers\Admin;

use App\Shell\Services\Bin;
use App\Shell\Support\FlashToast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BinController
{
    public function index(Bin $bin): Response
    {
        return Inertia::render('Shell/Pages/Admin/Bin', [
            'entries' => $bin->entries(),
            'days' => Bin::DAYS,
        ]);
    }

    public function restore(Bin $bin, string $kind, int $id): RedirectResponse
    {
        abort_unless($bin->restore($kind, $id), 404);

        FlashToast::success('Restored.');

        return redirect()->route('admin.bin.index');
    }
}
