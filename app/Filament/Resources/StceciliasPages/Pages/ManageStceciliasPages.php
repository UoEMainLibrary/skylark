<?php

namespace App\Filament\Resources\StceciliasPages\Pages;

use App\Filament\Resources\StceciliasPages\StceciliasPageResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ManageStceciliasPages extends ListRecords
{
    protected static string $resource = StceciliasPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('createBlogPost')->label('New blog post')
                ->url(fn (): string => StceciliasPageResource::getUrl('create', ['blog' => 1]))
                ->visible(fn (): bool => StceciliasPageResource::canCreate()),
        ];
    }
}
