<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;

/**
 * Résultat d'un point de la check-list mécanique au retour (lot E3b).
 */
enum MechanicalCheckResult: string implements PresentsStatus
{
    case Ok = 'ok';
    case Watch = 'watch';
    case Fault = 'fault';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'Bon',
            self::Watch => 'À surveiller',
            self::Fault => 'À réparer',
        };
    }

    public function glyph(): string
    {
        return match ($this) {
            self::Ok => '●',
            self::Watch => '▲',
            self::Fault => '!',
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Ok => Tone::Success,
            self::Watch => Tone::Warning,
            self::Fault => Tone::Danger,
        };
    }

    public function healthLevel(): VehicleHealthLevel
    {
        return match ($this) {
            self::Ok => VehicleHealthLevel::Good,
            self::Watch => VehicleHealthLevel::Watch,
            self::Fault => VehicleHealthLevel::Action,
        };
    }
}
