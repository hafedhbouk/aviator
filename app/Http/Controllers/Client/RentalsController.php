<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\Rentals\MyRentals;
use App\Domain\CustomerPortal\Rentals\RentalDocument;
use App\Support\Files\PrivateFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * « Mes locations » (C-Locations, L-13, L-14) : trois onglets sans JavaScript (paramètre
 * `onglet`), contrat et état des lieux de départ en PDF. Document d'un autre client, d'un
 * compte non rattaché ou adresse inconnue : 404, sans distinction (RG-19, scénario 18).
 */
class RentalsController
{
    public function index(Request $request, MyRentals $rentals): View
    {
        $overview = $rentals->overview();
        $tab = $request->query('onglet');
        $tabs = [MyRentals::TAB_UPCOMING => 'À venir', MyRentals::TAB_CURRENT => 'En cours', MyRentals::TAB_PAST => 'Passées'];

        return view('client.pages.rentals', [
            'overview' => $overview,
            'tabs' => $tabs,
            'tab' => is_string($tab) && isset($tabs[$tab]) ? $tab : $overview->defaultTab(),
        ]);
    }

    public function contract(string $rental, MyRentals $rentals): Response|BinaryFileResponse
    {
        return $this->send($rentals->contractPdf($rental));
    }

    public function departureInspection(string $rental, MyRentals $rentals): Response|BinaryFileResponse
    {
        return $this->send($rentals->departureInspection($rental));
    }

    private function send(?RentalDocument $document): Response|BinaryFileResponse
    {
        abort_if($document === null, 404);

        if ($document->path !== null) {
            return PrivateFiles::response($document->path, $document->filename);
        }

        return new Response((string) $document->bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$document->filename.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
