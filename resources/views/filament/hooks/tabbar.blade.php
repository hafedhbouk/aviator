@if (auth()->user() instanceof \App\Models\User)
    <x-av.tabbar :tabs="\App\Filament\Navigation\TopbarContext::mobileTabs(auth()->user())" />
@endif
