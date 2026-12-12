<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use Illuminate\Contracts\View\View;

/**
 * C-Accueil (L-06, L-07, L-23) : bandeau et présentation. La recherche (Client\SearchForm)
 * et les catégories arrivent au lot L6.
 */
class HomeController
{
    public function __invoke(): View
    {
        return view('client.pages.home');
    }
}
