{{-- Bas de BO-Users : rappel « désactivé, jamais supprimé » et matrice Rôles et permissions (section 3.1),
     tirée des permissions réellement attribuées aux rôles (App\Domain\Administration\PermissionMatrix, D92). --}}
@php
    $rows = app(\App\Domain\Administration\PermissionMatrix::class)->rows();
    $roles = \App\Support\Authorization\Role::cases();
@endphp
<div class="mt-2 flex flex-col gap-6">
    <p class="text-caption text-muted">Un utilisateur est désactivé, jamais supprimé : son historique reste dans le journal d'audit · compte de secours du super admin : à décider (Q2)</p>

    <section aria-labelledby="matrix" class="av-card min-w-0 overflow-hidden rounded-lg border border-line bg-surface">
        <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
            <h2 id="matrix" class="text-title-3 font-semibold text-ink">Rôles et permissions (section 3.1)</h2>
            <p class="text-caption text-muted">lus dans les droits attribués à chaque profil ; contrôlés côté serveur</p>
        </header>
        <div class="overflow-x-auto">
            <table class="w-full min-w-2xl text-label">
                <thead class="bg-bg text-caption font-semibold text-ink-700">
                    <tr>
                        <th scope="col" class="px-5 py-2.5 text-start">Permission</th>
                        @foreach ($roles as $role)
                            <th scope="col" class="px-4 py-2.5 text-center">{{ $role->label() }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-t border-line" data-permission="{{ $row['permission'] }}">
                            <th scope="row" class="px-5 py-2.5 text-start font-normal text-ink">{{ $row['label'] }}</th>
                            @foreach ($roles as $role)
                                <td class="px-4 py-2.5 text-center">
                                    @if ($row['roles'][$role->value])
                                        <span class="font-semibold text-success-700"><span aria-hidden="true">●</span> oui</span>
                                    @else
                                        <span class="text-muted"><span aria-hidden="true">—</span><span class="sr-only">non</span></span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
