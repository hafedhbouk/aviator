<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/*
 * Journaux comptables (phase 8, D72) : format CSV par défaut de Q82, réglable par le super
 * admin sans code à la réponse du cabinet (Q1).
 */
return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('exports.csv_separator', ';');
        $this->migrator->add('exports.date_format', 'd/m/Y');
        $this->migrator->add('exports.decimal_separator', ',');
    }

    public function down(): void
    {
        $this->migrator->delete('exports.csv_separator');
        $this->migrator->delete('exports.date_format');
        $this->migrator->delete('exports.decimal_separator');
    }
};
