<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Privacy\MyData;
use App\Http\Controllers\Client\Concerns\StartsCustomerSession;
use App\Settings\OnlineSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * « Mes données personnelles » de C-Compte (L-05, D119, lot L17) : export après nouvelle
 * saisie du mot de passe, demande de suppression du compte.
 */
class PersonalDataController
{
    use StartsCustomerSession;

    public function __construct(private readonly CustomerPortal $portal, private readonly MyData $data) {}

    public function exportForm(): View
    {
        return view('client.pages.data-export');
    }

    public function export(Request $request): Response
    {
        $input = $request->validate([
            'password' => ['required', 'string', 'max:190'],
            'format' => ['required', Rule::in([MyData::FORMAT_JSON, MyData::FORMAT_PDF])],
        ], [], ['password' => 'mot de passe']);

        $account = $this->portal->account();
        abort_if($account === null, 403);

        $this->data->confirmPassword($account, (string) $input['password']);
        $export = $this->data->export($account, (string) $input['format']);
        $name = 'mes-donnees-aviator-'.now()->format('Y-m-d');

        if ($input['format'] === MyData::FORMAT_PDF) {
            return response($this->data->pdf($export), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        return response((string) json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.json"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function deletionForm(): View
    {
        return view('client.pages.account-deletion', ['blocker' => $this->data->deletionBlocker()]);
    }

    public function requestDeletion(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'password' => ['required', 'string', 'max:190'],
            'confirm' => ['accepted'],
        ], [
            'confirm.accepted' => 'Cochez la case pour confirmer la suppression de votre compte.',
        ], ['password' => 'mot de passe']);

        $account = $this->portal->account();
        abort_if($account === null, 403);

        $this->data->requestDeletion($account, (string) $input['password']);
        $this->endCustomerSession($request);

        return redirect()->route('client.account-closed')->with('account_closed', true);
    }

    public function closed(Request $request, OnlineSettings $settings): View|RedirectResponse
    {
        if (! $request->session()->get('account_closed', false)) {
            return redirect()->route('client.home');
        }

        return view('client.pages.account-closed', ['days' => $settings->deletion_due_days]);
    }
}
