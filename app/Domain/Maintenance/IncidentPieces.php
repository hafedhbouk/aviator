<?php

declare(strict_types=1);

namespace App\Domain\Maintenance;

use App\Enums\DamageDocumentKind;
use App\Enums\IncidentStatus;
use App\Enums\IncidentStepKind;
use App\Enums\InspectionType;
use App\Enums\MaintenanceAmountKind;
use App\Enums\MaintenanceOrderStatus;
use App\Models\DamageFileDocument;
use App\Models\Incident;
use App\Models\IncidentStep;
use App\Models\InspectionPhoto;
use App\Models\MaintenanceOrder;

/**
 * Pièces du dossier d'un sinistre (complément « Évolutions du parc », lot C3), cochées au fil
 * des étapes : constat, devis, facture de réparation, photos de l'état des lieux du contrat.
 * Chaque pièce est retrouvée là où elle est déjà jointe, sans nouvelle saisie :
 *
 * - **constat** : constat du sinistre, ou pièce « constat » du dossier de dommage rattaché ;
 * - **devis** : étape « Devis du garage reçu » avec sa pièce, justificatif d'une réparation
 *   rattachée saisie en devis, ou pièce « devis » du dossier de dommage ;
 * - **facture** : justificatif d'une réparation saisie en facture, étape « Réparation terminée »
 *   avec sa pièce, ou pièce « facture » du dossier de dommage ;
 * - **photos** : photos du départ et du retour du contrat du sinistre, jointes d'office.
 *
 * Une pièce manquante n'est « à joindre » qu'à partir de l'étape où elle est attendue : le constat
 * et les photos dès la déclaration, le devis dès l'expertise (ou une réparation ouverte), la
 * facture dès qu'une réparation est terminée. Sinistre sans contrat : photos sans objet ; sinistre
 * clos sans réparation : facture sans objet. Lecture seule ; les droits sur chaque fichier restent
 * ceux de son contrôleur (la page n'affiche que les liens autorisés).
 */
final class IncidentPieces
{
    public const PRESENT = 'present';

    public const MISSING = 'missing';

    public const LATER = 'later';

    public const NOT_APPLICABLE = 'not_applicable';

    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     state: string,
     *     note: string,
     *     sources: list<array{label: string, type: string, id: int}>,
     * }>
     */
    public function for(Incident $incident): array
    {
        $incident->loadMissing(['steps', 'repairOrders']);
        $steps = $incident->steps->filter(fn (IncidentStep $step): bool => $step->file_path !== null);
        $orders = $incident->repairOrders->filter(fn (MaintenanceOrder $order): bool => $order->status !== MaintenanceOrderStatus::Cancelled);
        $documents = $incident->damage_file_id === null ? collect()
            : DamageFileDocument::query()->where('damage_file_id', $incident->damage_file_id)->orderBy('id')->get();
        $document = fn (DamageDocumentKind $kind): array => $documents->filter(fn (DamageFileDocument $item): bool => $item->kind === $kind)
            ->map(fn (DamageFileDocument $item): array => ['label' => $kind->label().' (dossier de dommage)', 'type' => 'damage-document', 'id' => $item->id])
            ->values()->all();
        $step = fn (IncidentStepKind $kind): array => $steps->filter(fn (IncidentStep $item): bool => $item->kind === $kind)
            ->map(fn (IncidentStep $item): array => ['label' => $kind->label(), 'type' => 'incident-step', 'id' => $item->id])
            ->values()->all();
        $order = fn (MaintenanceAmountKind $kind): array => $orders->filter(fn (MaintenanceOrder $item): bool => $item->amount_kind === $kind && $item->file_path !== null)
            ->map(fn (MaintenanceOrder $item): array => ['label' => $kind->label().' · '.$item->number, 'type' => 'maintenance-order', 'id' => $item->id])
            ->values()->all();

        $assessed = $incident->status !== IncidentStatus::Open || $orders->isNotEmpty() || $incident->steps->contains('kind', IncidentStepKind::QuoteReceived);
        $repaired = $orders->contains('status', MaintenanceOrderStatus::Done) || $incident->steps->contains('kind', IncidentStepKind::RepairDone);
        $report = $incident->report_file_path === null ? [] : [['label' => 'Constat du sinistre', 'type' => 'incident-report', 'id' => $incident->id]];
        $invoices = [...$order(MaintenanceAmountKind::Invoice), ...$step(IncidentStepKind::RepairDone), ...$document(DamageDocumentKind::RepairInvoice)];

        return [
            $this->piece('report', 'Constat', [...$report, ...$document(DamageDocumentKind::Report)], true, 'Dès la déclaration'),
            $this->piece('quote', 'Devis de réparation', [...$step(IncidentStepKind::QuoteReceived), ...$order(MaintenanceAmountKind::Quote), ...$document(DamageDocumentKind::Quote)],
                $assessed, 'À l’expertise'),
            $incident->status === IncidentStatus::Closed && $orders->isEmpty() && ! $repaired && $invoices === []
                ? $this->notApplicable('invoice', 'Facture de réparation', 'Sinistre clos sans réparation')
                : $this->piece('invoice', 'Facture de réparation', $invoices, $repaired, 'À la fin de la réparation'),
            $this->photos($incident),
        ];
    }

    /**
     * @return array{key: string, label: string, state: string, note: string, sources: list<array{label: string, type: string, id: int}>}
     */
    private function photos(Incident $incident): array
    {
        if ($incident->contract_id === null) {
            return $this->notApplicable('photos', 'Photos de l’état des lieux', 'Sinistre sans contrat');
        }

        $photos = InspectionPhoto::query()->whereHas('inspection', fn ($query) => $query->where('contract_id', $incident->contract_id))
            ->with('inspection')->get();
        $departure = $photos->filter(fn (InspectionPhoto $photo): bool => $photo->inspection->type === InspectionType::Departure)->count();
        $return = $photos->count() - $departure;

        return [
            'key' => 'photos',
            'label' => 'Photos de l’état des lieux',
            'state' => $photos->isEmpty() ? self::MISSING : self::PRESENT,
            'note' => $photos->isEmpty() ? 'Aucune photo au départ ni au retour du contrat' : "Jointes d’office : {$departure} au départ, {$return} au retour",
            'sources' => $photos->isEmpty() ? [] : [['label' => 'Photos départ / retour', 'type' => 'contract-photos', 'id' => $incident->contract_id]],
        ];
    }

    /**
     * @param  list<array{label: string, type: string, id: int}>  $sources
     * @return array{key: string, label: string, state: string, note: string, sources: list<array{label: string, type: string, id: int}>}
     */
    private function piece(string $key, string $label, array $sources, bool $expected, string $when): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'state' => $sources !== [] ? self::PRESENT : ($expected ? self::MISSING : self::LATER),
            'note' => $sources !== [] ? (count($sources) === 1 ? 'Jointe' : count($sources).' pièces jointes') : ($expected ? 'À joindre' : 'Attendue plus tard · '.mb_strtolower($when)),
            'sources' => $sources,
        ];
    }

    /**
     * @return array{key: string, label: string, state: string, note: string, sources: list<array{label: string, type: string, id: int}>}
     */
    private function notApplicable(string $key, string $label, string $note): array
    {
        return ['key' => $key, 'label' => $label, 'state' => self::NOT_APPLICABLE, 'note' => $note, 'sources' => []];
    }
}
