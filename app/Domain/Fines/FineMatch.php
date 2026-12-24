<?php

declare(strict_types=1);

namespace App\Domain\Fines;

use App\Enums\FineMatchState;
use App\Models\Contract;

/**
 * Résultat de la recherche du contrat d'une amende (lot E6) : état, contrat retenu (trouvé
 * sans doute possible), contrats à vérifier près d'un départ ou d'un retour, agence concernée.
 */
final readonly class FineMatch
{
    /**
     * @param  list<Contract>  $candidates  contrats en cours ou proches de l'infraction, du plus ancien au plus récent
     */
    public function __construct(
        public FineMatchState $state,
        public ?Contract $contract,
        public array $candidates,
        public int $agencyId,
    ) {}
}
