<?php

namespace App\Filament\Resources\Orders\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Repeater::make('items')
                    ->schema([
                        TextInput::make('name')
                            ->required(),
                    ])
                    // The crash only happens for repeaters that use itemLabel(),
                    // because getItemLabel() is the only place the child schema is
                    // dereferenced (->getStateSnapshot()) without a null check.
                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null),
            ]);
    }
}
