<?php

declare(strict_types=1);

namespace App\Filament\Resources\ActivityLogs\Pages;

use App\Domain\Administration\AuditTrail;
use App\Enums\AuditCategory;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Journal d'audit (BO-Audit, J-04, J-05, D92) : pastilles de type, utilisateur et jour ;
 * liste (heure, utilisateur, opération et objet, type) et détail de la ligne choisie (méta,
 * avant et après, adresse IP et appareil). Lecture seule ; export journalisé. Super admin
 * seul (ActivityPolicy, Q107). Classement et filtres : App\Domain\Administration\AuditTrail.
 */
class ListActivityLogs extends Page
{
    protected static string $resource = ActivityLogResource::class;

    protected string $view = 'filament.audit.index';

    protected static ?string $title = 'Journal d\'audit';

    #[Url(as: 'type')]
    public ?string $category = null;

    #[Url(as: 'utilisateur')]
    public ?string $causer = null;

    #[Url(as: 'jour')]
    public ?string $day = null;

    public ?int $selected = null;

    public int $limit = AuditTrail::PAGE;

    public function mount(): void
    {
        abort_unless(ActivityLogResource::canViewAny(), 403);
    }

    public function getSubheading(): string
    {
        return 'Opérations sensibles et historique des modifications (J-04, J-05) · en lecture seule, rien ne peut y être effacé';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exporter')
                ->color('gray')
                ->action(fn (): BinaryFileResponse => $this->export()),
        ];
    }

    public function filterCategory(?string $category): void
    {
        $this->category = AuditCategory::tryFrom((string) $category)?->value;
        $this->selected = null;
        $this->limit = AuditTrail::PAGE;
    }

    public function select(int $id): void
    {
        $this->selected = $id;
    }

    public function more(): void
    {
        $this->limit += AuditTrail::PAGE;
    }

    /**
     * @return list<array{value: ?string, label: string, active: bool}>
     */
    public function filters(): array
    {
        return [
            ['value' => null, 'label' => 'Tout', 'active' => $this->category === null],
            ...array_map(fn (AuditCategory $c): array => [
                'value' => $c->value,
                'label' => $c->label(),
                'active' => $this->category === $c->value,
            ], AuditCategory::FILTERS),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function causerOptions(): array
    {
        return User::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array{rows: list<array<string, mixed>>, more: bool}
     */
    public function entries(): array
    {
        $trail = app(AuditTrail::class);
        $entries = $this->baseQuery()->limit($this->limit + 1)->get();
        $withDate = $this->day === null;

        $rows = $entries->take($this->limit)->map(fn (Activity $entry): array => [
            'id' => $entry->id,
            'time' => $entry->created_at?->timezone('Africa/Tunis')->format($withDate ? 'd/m H:i' : 'H:i') ?? '',
            'user' => $trail->causerName($entry),
            'operation' => $trail->operation($entry),
            'object' => $trail->subjectLabel($entry),
            'category' => $trail->categoryOf($entry),
            'selected' => $entry->id === $this->selected,
        ])->values()->all();

        return ['rows' => $rows, 'more' => $entries->count() > $this->limit];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(): ?array
    {
        if ($this->selected === null) {
            return null;
        }

        $entry = Activity::query()->with(['causer', 'subject'])->find($this->selected);

        if ($entry === null) {
            return null;
        }

        $trail = app(AuditTrail::class);

        return [
            'title' => $trail->operation($entry),
            'meta' => implode(' · ', array_filter([
                $trail->causerName($entry),
                $entry->created_at?->timezone('Africa/Tunis')->format('d/m/Y H:i:s'),
                $trail->subjectLabel($entry),
            ])),
            'category' => $trail->categoryOf($entry),
            'event' => $entry->event,
            'changes' => $trail->changes($entry),
            'context' => $trail->context($entry),
            'origin' => implode(' · ', array_filter([
                $entry->getAttribute('ip_address'),
                $entry->getAttribute('device'),
            ])) ?: 'Non enregistrés (console, file, ou entrée antérieure à la phase 9)',
        ];
    }

    public function export(): BinaryFileResponse
    {
        /** @var User $actor */
        $actor = auth()->user();
        $file = app(AuditTrail::class)->export($actor, ...$this->filterArgs());

        return response()->download($file['path'], $file['name'])->deleteFileAfterSend();
    }

    /**
     * @return Builder<Activity>
     */
    private function baseQuery(): Builder
    {
        return app(AuditTrail::class)->query(...$this->filterArgs());
    }

    /**
     * @return array{0: ?AuditCategory, 1: ?int, 2: ?CarbonImmutable}
     */
    private function filterArgs(): array
    {
        $day = null;

        if (is_string($this->day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->day) === 1) {
            $day = CarbonImmutable::createFromFormat('Y-m-d', $this->day, 'Africa/Tunis') ?: null;
        }

        return [
            AuditCategory::tryFrom((string) $this->category),
            is_numeric($this->causer) ? (int) $this->causer : null,
            $day,
        ];
    }
}
