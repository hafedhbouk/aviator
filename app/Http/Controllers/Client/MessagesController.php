<?php

declare(strict_types=1);

namespace App\Http\Controllers\Client;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Messages\MyMessages;
use App\Domain\CustomerPortal\Reviews\MyReviews;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * « Messages » (C-Messages, L-18, L-19) : carte d'avis sur la dernière location, fils du client, nouveau message, réponse dans un fil
 * ouvert, par l'ULID du fil. Fil d'un autre client ou inconnu : 404 (RG-19). Règles :
 * MyMessages.
 */
class MessagesController
{
    private const FIELDS = [MyMessages::FIELD_TYPE, MyMessages::FIELD_RENTAL, MyMessages::FIELD_SUBJECT, MyMessages::FIELD_BODY];

    public function index(Request $request, CustomerPortal $portal, MyMessages $messages, MyReviews $reviews): View
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        // Fils lus avant de marquer les réponses lues : la page signale encore les nouvelles.
        $threads = $messages->threads();
        $messages->markRead();

        return view('client.pages.messages', [
            'threads' => $threads,
            'canSend' => $messages->canSend($account),
            'opened' => (string) $request->query('fil', ''),
            // Carte d'avis (L-19, lot L14) : dernière location clôturée pas encore notée.
            'review' => $reviews->latestToReview(),
        ]);
    }

    public function create(CustomerPortal $portal, MyMessages $messages): View|RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        if (! $messages->canSend($account)) {
            return redirect()->route('client.messages');
        }

        return view('client.pages.message-form', ['form' => $messages->form()]);
    }

    public function store(Request $request, CustomerPortal $portal, MyMessages $messages): RedirectResponse
    {
        $account = $portal->account();
        abort_if($account === null, 404);

        $message = $messages->send($account, $request->only(self::FIELDS));

        return redirect()->route('client.messages', ['fil' => $message->ulid])
            ->with('status', 'Message envoyé à l\'agence : elle vous répond ici, et vous êtes prévenu par notification.');
    }

    public function reply(string $thread, Request $request, MyMessages $messages): RedirectResponse
    {
        try {
            $message = $messages->reply($thread, $request->only([MyMessages::FIELD_BODY]));
        } catch (ValidationException $exception) {
            return redirect()->route('client.messages', ['fil' => $thread])
                ->withErrors($exception->errors(), 'reply')->withInput();
        }

        abort_if($message === null, 404);

        return redirect()->route('client.messages', ['fil' => $message->ulid])->with('status', 'Réponse envoyée à l\'agence.');
    }
}
