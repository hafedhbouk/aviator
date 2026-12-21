<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Pages\PublicPages;
use App\Domain\Site\PublicSite;
use App\Domain\Site\VisitorMessages;
use App\Http\Client\ClientNavigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pages publiques (L-23, D121, lot L16), liées du pied de page des visiteurs :
 * Agences et horaires, Conditions de location, Confidentialité, Contact. Formulaire de contact
 * des visiteurs (D128, lot S5) : règles dans VisitorMessages ; un client connecté écrit depuis
 * « Messages ». Site ouvert (lot R5) : agences et contact en pleine largeur, sujet du message.
 */
class PublicPagesController
{
    public function __construct(private readonly PublicPages $pages) {}

    public function agencies(PublicSite $site): View
    {
        return view('client.pages.agencies', ['agencies' => $this->pages->agencies(), 'siteOpen' => $site->isOpen()]);
    }

    public function terms(): View
    {
        return view('client.pages.legal', [
            'heading' => __('Conditions de location'),
            'text' => $this->pages->legalText(PublicPages::TERMS),
        ]);
    }

    public function privacy(): View
    {
        return view('client.pages.legal', [
            'heading' => __('Politique de confidentialité'),
            'text' => $this->pages->legalText(PublicPages::PRIVACY),
        ]);
    }

    public function contact(CustomerPortal $portal, VisitorMessages $messages, PublicSite $site): View
    {
        $signedIn = ClientNavigation::areaIsOpen() && $portal->account() !== null;

        return view('client.pages.contact', [
            'text' => $this->pages->contactText(),
            'company' => $this->pages->company(),
            'agencies' => $this->pages->agencies(),
            'signedIn' => $signedIn,
            'formOpen' => $messages->isOpen() && ! $signedIn,
            'retentionMonths' => $messages->retentionMonths(),
            'siteOpen' => $site->isOpen(),
        ]);
    }

    public function send(Request $request, VisitorMessages $messages): RedirectResponse
    {
        abort_unless($messages->isOpen(), 404);

        $messages->send($request->only(VisitorMessages::FIELDS));

        return redirect()->route('client.contact')->with('status', 'Message envoyé. L\'agence vous répond par téléphone ou par e-mail.');
    }
}
