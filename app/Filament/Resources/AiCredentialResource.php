<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AiCredentialResource\Pages;
use App\Models\AiCredential;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AiCredentialResource extends Resource
{
    protected static ?string $model = AiCredential::class;

    protected static ?string $navigationIcon = 'heroicon-o-key';

    protected static ?string $navigationLabel = 'Kredensial AI';

    protected static ?string $modelLabel = 'kredensial AI';

    protected static ?string $pluralModelLabel = 'kredensial AI';

    protected static ?string $navigationGroup = 'Pengaturan Sistem';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Pengaturan Provider AI')
                    ->description('API key dienkripsi saat disimpan dan tidak ditampilkan kembali.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('provider_name')
                            ->label('Nama provider')
                            ->required()
                            ->maxLength(50)
                            ->helperText('Untuk adapter Gemini, gunakan nama "Gemini". Model diatur melalui GEMINI_MODEL.'),
                        TextInput::make('priority')
                            ->label('Prioritas')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required()
                            ->default(1),
                        TextInput::make('api_key')
                            ->label('API key')
                            ->password()
                            ->autocomplete('new-password')
                            ->maxLength(4096)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->afterStateHydrated(fn (TextInput $component): TextInput => $component->state(null))
                            ->helperText('Wajib diisi saat membuat. Kosongkan saat mengedit untuk mempertahankan key saat ini.')
                            ->columnSpanFull(),
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                'active' => 'Aktif',
                                'exhausted' => 'Habis',
                            ])
                            ->required()
                            ->default('active'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider_name')
                    ->label('Provider')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('priority')
                    ->label('Prioritas')
                    ->numeric()
                    ->sortable(),
                BadgeColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Aktif',
                        'exhausted' => 'Habis',
                    })
                    ->colors([
                        'success' => 'active',
                        'warning' => 'exhausted',
                    ]),
                TextColumn::make('updated_at')
                    ->label('Terakhir diperbarui')
                    ->dateTime('d-m-Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'exhausted' => 'Habis',
                    ]),
            ])
            ->actions([
                EditAction::make()
                    ->label('Ubah'),
                DeleteAction::make()
                    ->label('Hapus'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Hapus pilihan'),
                ]),
            ])
            ->defaultSort('priority');
    }

    public static function getRelations(): array
    {
        return [
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAiCredentials::route('/'),
            'create' => Pages\CreateAiCredential::route('/create'),
            'edit' => Pages\EditAiCredential::route('/{record}/edit'),
        ];
    }
}
