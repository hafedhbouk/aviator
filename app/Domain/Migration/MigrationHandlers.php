<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Enums\MigrationType;

/**
 * Types de reprise disponibles (D95), enregistrés dans AppServiceProvider au fil des
 * lots de la phase 10. Un type sans traitement est affiché mais refusé.
 */
final class MigrationHandlers
{
    /** @var array<string, MigrationHandler> */
    private array $handlers = [];

    /**
     * @param  iterable<MigrationHandler>  $handlers
     */
    public function __construct(iterable $handlers = [])
    {
        foreach ($handlers as $handler) {
            $this->handlers[$handler->type()->value] = $handler;
        }
    }

    public function has(MigrationType $type): bool
    {
        return isset($this->handlers[$type->value]);
    }

    public function for(MigrationType $type): MigrationHandler
    {
        return $this->handlers[$type->value]
            ?? throw MigrationException::importNotAllowed('la reprise « '.$type->label().' » n\'est pas encore disponible');
    }
}
