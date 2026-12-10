<?php

namespace App\MiniApps\Mailbox\Controllers;

use App\MiniApps\Mailbox\Actions\SavePrompt;
use App\Shell\Support\FlashToast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SavedPromptsController
{
    public function store(Request $request, SavePrompt $action): RedirectResponse
    {
        $action($request->all(), $request->user());
        FlashToast::success('Prompt saved.');

        return redirect()->back();
    }

    public function destroy(Request $request, int $prompt): RedirectResponse
    {
        SavePrompt::remove($prompt, $request->user());
        FlashToast::success('Prompt removed.');

        return redirect()->back();
    }
}
