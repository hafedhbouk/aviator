<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Profile\MyDrivers;
use App\Settings\ReservationSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * C-Compte, « Conducteurs supplémentaires » (L-03) : ajout, modification, retrait, par
 * l'ULID du conducteur. Conducteur d'un autre client, cité dans un contrat ou compte sans
 * fiche : 404. Règles : MyDrivers.
 */
class DriversController
{
    private const FIELDS = ['first_name', 'last_name', 'license_number', 'birth_date', 'license_issued_on', 'license_expires_on', 'license_country'];

    public function create(CustomerPortal $portal, MyDrivers $drivers, ReservationSettings $settings): View
    {
        $account = $portal->account();
        $form = $account === null ? null : $drivers->form($account);
        abort_if($form === null, 404);

        return view('client.pages.driver-form', ['form' => $form, 'settings' => $settings]);
    }

    public function store(Request $request, CustomerPortal $portal, MyDrivers $drivers): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null || $drivers->form($account) === null, 404);

        $drivers->save($account, null, $request->only(self::FIELDS));

        return redirect()->route('client.account')->with('status', 'Conducteur ajouté. L\'agence vérifie son permis avant le départ.');
    }

    public function edit(string $driver, CustomerPortal $portal, MyDrivers $drivers, ReservationSettings $settings): View
    {
        $account = $portal->account();
        $form = $account === null ? null : $drivers->form($account, $driver);
        abort_if($form === null, 404);

        return view('client.pages.driver-form', ['form' => $form, 'settings' => $settings]);
    }

    public function update(string $driver, Request $request, CustomerPortal $portal, MyDrivers $drivers): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null || $drivers->form($account, $driver) === null, 404);

        $drivers->save($account, $driver, $request->only(self::FIELDS));

        return redirect()->route('client.account')->with('status', 'Conducteur modifié.');
    }

    public function destroy(string $driver, CustomerPortal $portal, MyDrivers $drivers): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null || ! $drivers->remove($driver), 404);

        return redirect()->route('client.account')->with('status', 'Conducteur retiré de votre fiche.');
    }
}
