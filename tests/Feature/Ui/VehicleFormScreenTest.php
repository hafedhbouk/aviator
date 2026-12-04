<?php

use App\Filament\Resources\Vehicles\VehicleResource;
use App\Support\Authorization\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Formulaire du véhicule (BO-Vehicule-Form) : titre, sommaire, sections numérotées avec
 * références, mode de financement en cartes, bouton « Enregistrer le véhicule ».
 */

it('compose le formulaire du véhicule comme la maquette', function (): void {
    $this->actingAs(withTwoFactor(userWithProfile(Role::Admin)))
        ->get(VehicleResource::getUrl('create'))
        ->assertOk()
        ->assertSee('Ajouter un véhicule')
        ->assertSee('Sections du formulaire')
        ->assertSeeInOrder(['1. Identification', '2. Rattachement et kilométrage', '3. Acquisition et financement'])
        ->assertSee('B-03 · B-04')
        ->assertSee('av-radio-cards', false)
        ->assertSee('Enregistrer le véhicule')
        ->assertSee('Nouveau véhicule');
});
