<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ErrorReportResource\Pages\ListErrorReports;
use App\Models\ErrorReport;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ErrorReportResource extends Resource
{
    protected static ?string $model = ErrorReport::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bug-ant';

    protected static string|\UnitEnum|null $navigationGroup = 'Super Admin';

    protected static ?string $navigationLabel = 'Bug Catcher';

    protected static ?string $modelLabel = 'bug';

    public static function canAccess(): bool
    {
        return auth('admin')->user()?->isSuperAdmin() ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('source')->label('Where')->badge(),
                TextColumn::make('message')->label('What broke')->wrap()->searchable()->description(fn (ErrorReport $record) => $record->url),
                TextColumn::make('times')->sortable(),
                TextColumn::make('last_seen_at')->label('Last seen')->since()->sortable(),
            ])
            ->defaultSort('last_seen_at', 'desc')
            ->filters([SelectFilter::make('source')->label('Where')->options(['lms-server' => 'LMS server', 'student-site' => 'Student site', 'website' => 'Website'])])
            ->recordActions([
                Action::make('details')->icon('heroicon-o-eye')->modalSubmitAction(false)
                    ->modalHeading(fn (ErrorReport $record) => $record->message)
                    ->modalDescription(fn (ErrorReport $record) => $record->detail ?: 'No further detail.'),
                DeleteAction::make()->label('Fixed')->icon('heroicon-o-check'),
            ])
            ->toolbarActions([DeleteBulkAction::make()->label('Mark fixed')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListErrorReports::route('/')];
    }
}
