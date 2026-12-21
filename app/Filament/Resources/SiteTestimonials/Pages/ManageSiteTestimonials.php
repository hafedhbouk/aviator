<?php

namespace App\Filament\Resources\SiteTestimonials\Pages;

use App\Filament\Resources\SiteTestimonials\SiteTestimonialResource;
use App\Models\SiteTestimonial;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSiteTestimonials extends ManageRecords
{
    protected static string $resource = SiteTestimonialResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->createAnother(false)->using(fn (array $data): SiteTestimonial => SiteTestimonialResource::save(null, $data)),
        ];
    }
}
