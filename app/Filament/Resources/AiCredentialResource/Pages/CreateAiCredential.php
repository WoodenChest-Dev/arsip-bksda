<?php

namespace App\Filament\Resources\AiCredentialResource\Pages;

use App\Filament\Resources\AiCredentialResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateAiCredential extends CreateRecord
{
    protected static string $resource = AiCredentialResource::class;

    protected static ?string $title = 'Tambah Kredensial AI';
}
