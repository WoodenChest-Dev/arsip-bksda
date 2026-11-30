<?php

namespace App\Filament\Resources\DataTerpilahResource\Pages;

use App\Filament\Resources\DataTerpilahResource;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListDataTerpilahs extends ListRecords
{
    protected static string $resource = DataTerpilahResource::class;

    public function getTabs(): array
    {
        return [
            'semua' => Tab::make('Semua Arsip'),
            'lengkap' => Tab::make('Lengkap')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_lengkap', true)),
            'belum-lengkap' => Tab::make('Data Belum Lengkap')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('is_lengkap', false)),
            'perlu-verifikasi' => Tab::make('Perlu Verifikasi OCR')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('butuh_verifikasi', true)),
        ];
    }
}
