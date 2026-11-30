<?php

namespace App\Filament\Resources\StceciliasPages\Pages;

use App\Filament\Resources\StceciliasPages\StceciliasPageResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStceciliasPage extends CreateRecord
{
    protected static string $resource = StceciliasPageResource::class;

    public function mount(): void
    {
        parent::mount();

        if (request()->boolean('blog')) {
            $this->data['slug'] = 'blog/';
        }
    }
}
