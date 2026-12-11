<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domain\Notifications\Exceptions\MandatoryNotificationException;
use App\Domain\Notifications\MyNotifications;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Bloc « Mes notifications » (J-13, D87), pour l'utilisateur connecté seulement : dans le
 * profil et dans BO-Outils. Règles : App\Domain\Notifications\MyNotifications.
 */
class MyNotificationsPanel extends Component
{
    public function toggle(string $group): void
    {
        $user = $this->user();
        $current = collect(app(MyNotifications::class)->groups($user))->firstWhere('key', $group);

        if ($current === null) {
            return; // groupe que l'utilisateur ne reçoit pas
        }

        try {
            app(MyNotifications::class)->set($user, $group, ! $current['enabled']);
        } catch (MandatoryNotificationException $exception) {
            Notification::make()->warning()->title($exception->getMessage())->send();
        }
    }

    public function removeDevice(int $subscriptionId): void
    {
        if (app(MyNotifications::class)->removeDevice($this->user(), $subscriptionId)) {
            Notification::make()->success()->title('Appareil retiré : il ne reçoit plus de notification.')->send();
        }
    }

    /** Après l'activation ou la désactivation du push sur ce navigateur. */
    #[On('push-devices-changed')]
    public function refreshDevices(): void {}

    public function render(): View
    {
        $user = $this->user();

        return view('filament.livewire.my-notifications', [
            'groups' => app(MyNotifications::class)->groups($user),
            'devices' => app(MyNotifications::class)->devices($user),
        ]);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
