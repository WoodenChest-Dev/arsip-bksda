<?php

namespace App\Filament\Resources\AiCredentialResource\Pages;

use App\Filament\Resources\AiCredentialResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAiCredential extends EditRecord
{
    protected static string $resource = AiCredentialResource::class;

    protected static ?string $title = 'Ubah Kredensial AI';

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('Hapus'),
        ];
    }
}
