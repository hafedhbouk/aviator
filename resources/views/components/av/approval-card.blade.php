{{-- x-av.approval-card (docs/ui/02-composants.md §6) : demande soumise au super admin.
     Type (Remise, Retenue sur caution, Liste noire, Dérogation), agence, objet, montant, demandeur et heure,
     justification ; slot « actions » : « Refuser » (danger-soft) puis « Approuver » (primary).
     Les décisions passent par les actions du domaine (App\Domain\Approvals), jamais par la vue. --}}
@props(['type', 'subject', 'agency' => null, 'requester' => null, 'at' => null, 'reason' => null, 'amount' => null, 'href' => null, 'actions' => null])
<article {{ $attributes->class('av-approval-card flex flex-col gap-3 rounded-lg border border-approval-200 bg-surface px-4 py-3 md:flex-row md:items-center') }}>
    <div class="min-w-0 flex-1">
        <p class="flex flex-wrap items-center gap-2 text-label font-semibold text-approval-700">
            <x-av.badge tone="approval" glyph="◷" :label="$type" />
            @if (filled($agency))
                <span class="text-muted">{{ $agency }}</span>
            @endif
        </p>
        <p class="mt-1 text-body font-semibold text-ink">
            @if ($href)
                <a href="{{ $href }}" class="text-lagon-700 hover:underline">{{ $subject }}</a>
            @else
                {{ $subject }}
            @endif
        </p>
        @if (filled($reason))
            <p class="text-caption text-ink-700">{{ $reason }}</p>
        @endif
        @if (filled($requester) || filled($at))
            <p class="text-caption text-muted tabular">{{ collect([$requester, $at])->filter()->implode(' · ') }}</p>
        @endif
    </div>
    @if (filled($amount))
        <p class="text-amount font-semibold text-marine tabular md:text-end">{{ $amount }}</p>
    @endif
    @if ($actions)
        <div class="flex gap-2 max-md:[&>*]:flex-1">{{ $actions }}</div>
    @endif
</article>
