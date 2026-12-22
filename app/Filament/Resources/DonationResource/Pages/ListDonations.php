<?php
namespace App\Filament\Resources\DonationResource\Pages;
use Filament\Actions\CreateAction;
use Filament\Actions\Action;
use App\Filament\Resources\DonationResource;
use App\Models\Donation;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListDonations extends ListRecords
{
    protected static string $resource = DonationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Add Manual Donation')),
            Action::make('settings')
                ->label(__('Settings'))
                ->icon('heroicon-o-cog-6-tooth')
                ->url(DonationResource::getUrl('settings')),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }
}
