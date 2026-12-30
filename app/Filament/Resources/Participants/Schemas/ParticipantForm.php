<?php

namespace App\Filament\Resources\Participants\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ParticipantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nip')
                    ->label('NIP')
                    ->required()
                    ->length(18)
                    ->rule('regex:/^\d{18}$/')
                    ->unique(ignoreRecord: true)
                    ->helperText('NIP terdiri dari 18 digit angka.'),
                TextInput::make('name')
                    ->label('Nama')
                    ->required()
                    ->maxLength(255),
            ]);
    }
}
