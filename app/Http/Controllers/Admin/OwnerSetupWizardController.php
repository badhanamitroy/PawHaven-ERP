<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OwnerSetupWizardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OwnerSetupWizardController extends Controller
{
    public function index(Request $request, OwnerSetupWizardService $wizard): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && $wizard->canAccess($user), 403);

        return view('admin.setup-wizard.index', [
            'wizardState' => $wizard->stateFor($user),
        ]);
    }

    public function dismiss(Request $request, OwnerSetupWizardService $wizard): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $wizard->canAccess($user), 403);

        $wizard->setDismissed($user, true);

        return back()->with('success', 'Setup wizard minimized. You can resume it anytime from the dashboard or sidebar.');
    }

    public function resume(Request $request, OwnerSetupWizardService $wizard): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $wizard->canAccess($user), 403);

        $wizard->setDismissed($user, false);

        return redirect()->route('admin.setup-wizard.index');
    }
}
