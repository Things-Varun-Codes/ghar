<?php

namespace App\MiniApps\Mailbox\Controllers;

use App\MiniApps\Mailbox\Actions\ArchiveExpenseGroup;
use App\MiniApps\Mailbox\Actions\CreateExpenseGroup;
use App\MiniApps\Mailbox\Actions\DeleteExpenseGroup;
use App\MiniApps\Mailbox\Actions\ReorderExpenseGroups;
use App\MiniApps\Mailbox\Actions\UpdateExpenseGroup;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Support\FlashToast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExpenseGroupsController
{
    public function store(Request $request, CreateExpenseGroup $action): RedirectResponse
    {
        $group = $action($request->all(), $request->user());

        FlashToast::success('Group created.');

        return redirect()->route('apps.our-exchange.expenses.groups.show', $group);
    }

    public function order(Request $request, ReorderExpenseGroups $action): RedirectResponse
    {
        $action($request->all(), $request->user());

        return redirect()->back();
    }

    public function update(Request $request, ExpenseGroup $group, UpdateExpenseGroup $action): RedirectResponse
    {
        $stillIn = $action($group, $request->all(), $request->user());

        FlashToast::success('Group updated.');

        // Someone who took themselves out can no longer open the page they were on.
        return $stillIn ? redirect()->back() : redirect()->route('apps.our-exchange.expenses.index');
    }

    public function archive(Request $request, ExpenseGroup $group, ArchiveExpenseGroup $action): RedirectResponse
    {
        $action($group, true, $request->user());

        FlashToast::success('Group archived.');

        return redirect()->back();
    }

    public function unarchive(Request $request, ExpenseGroup $group, ArchiveExpenseGroup $action): RedirectResponse
    {
        $action($group, false, $request->user());

        FlashToast::success('Group unarchived.');

        return redirect()->back();
    }

    public function destroy(Request $request, ExpenseGroup $group, DeleteExpenseGroup $action): RedirectResponse
    {
        $action($group, $request->user());

        FlashToast::success('Group deleted.');

        return redirect()->route('apps.our-exchange.expenses.index');
    }
}
