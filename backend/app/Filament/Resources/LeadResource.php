<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeadResource\Pages\ListLeads;
use App\Models\Lead;
use Filament\Resources\Resource;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Every captured lead and whether it reached Odoo. */
class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-plus';

    protected static ?string $navigationLabel = 'Leads & Odoo sync';

    public static function canViewAny(): bool
    {
        $admin = auth('admin')->user();

        return $admin && ($admin->isSuperAdmin() || $admin->isSiteManager());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('Lead')->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('source')->wrap(),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'synced' ? 'success' : 'warning'),
                TextColumn::make('attempts'),
                TextColumn::make('odoo_lead_id')->label('Odoo ID'),
                TextColumn::make('last_error')->limit(60)->tooltip(fn (Lead $record) => $record->last_error),
                TextColumn::make('created_at')->dateTime('d M Y, h:i A', 'Asia/Kolkata')->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'Pending', 'synced' => 'Synced'])])
            ->recordActions([
                Action::make('retry')->label('Retry now')->icon('heroicon-o-arrow-path')
                    ->visible(fn (Lead $record) => $record->status === 'pending')
                    ->action(fn (Lead $record) => $record->update(['next_attempt_at' => null])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLeads::route('/')];
    }
}
