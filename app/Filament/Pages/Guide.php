<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Guide extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'panduan';

    protected static ?string $title = 'Panduan';

    protected static string $view = 'filament.pages.guide';
}
