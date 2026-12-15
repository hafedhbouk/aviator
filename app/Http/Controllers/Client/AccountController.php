<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Notifications\MyNotifications;
use App\Domain\CustomerPortal\Profile\MyDocuments;
use App\Domain\CustomerPortal\Profile\MyProfile;
use App\Domain\CustomerPortal\Referral\Referrals;
use Illuminate\Contracts\View\View;

/**
 * C-Compte (L-03, L-04, L-20) : profil du client connecté (MyProfile), ses pièces
 * (MyDocuments), ses notifications (MyNotifications), son lien de parrainage (Referrals, L-22). Données personnelles (L-05) : PersonalDataController.
 */
class AccountController
{
    public function __invoke(CustomerPortal $portal, MyProfile $profile, MyDocuments $documents, MyNotifications $notifications, Referrals $referrals): View
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $overview = $profile->overview($account);

        return view('client.pages.account', [
            'account' => $account,
            'profile' => $overview,
            'documents' => $overview->hasRecord ? $documents->cards() : [],
            'notificationPreferences' => $notifications->preferences($account),
            'unreadNotifications' => $notifications->unreadCount(),
            'referralUrl' => ($code = $referrals->codeFor($account)) === null ? null : route('client.referral', ['code' => $code]),
        ]);
    }
}
