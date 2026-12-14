<?php

namespace App\Filament\Resources;

use App\Filament\Support\AssignCourseAction;
use App\Filament\Support\RemoveCourseAccessAction;
use App\Filament\Support\SuperAdminOnlyDeletes;
use App\Filament\Resources\CourseResource\RelationManagers\StudentsRelationManager;
use App\Filament\Resources\FreeMockTestCourseResource\Pages;
use App\Models\Course;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class FreeMockTestCourseResource extends Resource
{
    use SuperAdminOnlyDeletes;

    protected static ?string $model = Course::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?string $navigationLabel = 'Free Courses & Mock Tests';

    protected static ?string $modelLabel = 'Free Course / Mock Test';

    protected static ?string $pluralModelLabel = 'Free Courses & Mock Tests';

    protected static ?string $slug = 'free-mock-test-courses';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_free_catalog', true);
    }

    public static function canAccess(): bool
    {
        $admin = auth('admin')->user();
        if (! $admin) {
            return false;
        }

        return $admin->isSuperAdmin() || $admin->hasPermission('manage_courses');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Hidden::make('is_free_catalog')->default(true),
            TextInput::make('title')->required()->maxLength(150)->live(onBlur: true)
                ->afterStateUpdated(fn (Set $set, ?string $state, string $operation) => $operation === 'create' ? $set('slug', Str::slug($state)) : null),
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->helperText('Used in the public mock test / free course URL.'),
            Select::make('catalog_type')
                ->label('Catalog Type')
                ->options([
                    'mock_test' => 'Mock Test',
                    'course' => 'Free / Low-Cost Course',
                ])
                ->default('mock_test')
                ->required(),
            TextInput::make('price_inr')
                ->label('Selling Price (INR)')
                ->numeric()
                ->minValue(0)
                ->step('1')
                ->default(0)
                ->required()
                ->prefix('₹')
                ->helperText('0 = Free, 1 = ₹1 Promotional Mock Test, or enter any custom INR amount.'),
            TextInput::make('compare_at_price_inr')
                ->label('Original / MRP Price (INR)')
                ->numeric()
                ->minValue(0)
                ->step('1')
                ->prefix('₹')
                ->nullable()
                ->helperText('Optional strikethrough price shown on the card.'),
            TextInput::make('max_attempts')
                ->label('Default Max Attempts')
                ->numeric()
                ->minValue(0)
                ->nullable()
                ->helperText('Leave blank or 0 for unlimited attempts.'),
            DateTimePicker::make('starts_at')
                ->label('Available From')
                ->nullable(),
            DateTimePicker::make('ends_at')
                ->label('Available Until')
                ->nullable(),
            Toggle::make('is_active')
                ->label('Active')
                ->default(true)
                ->helperText('Inactive items cannot be accessed or purchased.'),
            Toggle::make('is_published')
                ->label('Published')
                ->default(true)
                ->helperText('Published items appear in the student Free & ₹1 Mock Tests catalog.'),
            Toggle::make('is_featured_promo')
                ->label('Feature in ₹1 Promo Strip')
                ->default(false)
                ->helperText('Highlights this item in the site-wide Testbook-style promo strip.'),
            TextInput::make('wordpress_product_id')
                ->label('WordPress Product ID (Optional)')
                ->maxLength(191),
            Textarea::make('description')->rows(3)->columnSpanFull(),
            FileUpload::make('thumbnail_path')->label('Thumbnail')->image()->disk('public')->directory('course-thumbnails'),

            Section::make('Access Validity & Expiry Rules')
                ->description('Access duration calculated from enrolment / purchase date.')
                ->schema([
                    Select::make('validity_type')
                        ->label('Validity Period')
                        ->options([
                            '6_months' => '6 Calendar Months (Default)',
                            '1_year' => '1 Calendar Year',
                            'custom' => 'Custom Duration / Fixed Expiry Date',
                            'lifetime' => 'Lifetime Access (No Expiry)',
                        ])
                        ->default('1_year')
                        ->required()
                        ->live(),
                    TextInput::make('validity_duration_months')
                        ->label('Custom Duration (Months)')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(120)
                        ->visible(fn ($get) => $get('validity_type') === 'custom'),
                    DatePicker::make('validity_fixed_expiry_date')
                        ->label('Or Fixed Expiry Date')
                        ->visible(fn ($get) => $get('validity_type') === 'custom'),
                ])->columns(3)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->weight('bold'),
                TextColumn::make('catalog_type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => $state === 'course' ? 'Free Course' : 'Mock Test')
                    ->color(fn (?string $state) => $state === 'course' ? 'info' : 'primary'),
                TextColumn::make('price_inr')
                    ->label('Price')
                    ->badge()
                    ->formatStateUsing(fn ($state) => (float) $state <= 0 ? 'FREE (₹0)' : '₹' . number_format((float) $state, 0))
                    ->color(fn ($state) => (float) $state <= 0 ? 'success' : ((float) $state <= 1 ? 'warning' : 'info'))
                    ->sortable(),
                TextColumn::make('tests_count')->counts('tests')->label('Tests'),
                TextColumn::make('students_count')->counts('students')->label('Enrolled'),
                IconColumn::make('is_published')->label('Published')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                IconColumn::make('is_featured_promo')->label('Promo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('catalog_type')
                    ->options([
                        'mock_test' => 'Mock Test',
                        'course' => 'Free / Low-Cost Course',
                    ]),
                TernaryFilter::make('is_published')->label('Published'),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                Action::make('curriculum')
                    ->label('Build course')
                    ->icon('heroicon-o-squares-plus')
                    ->color('primary')
                    ->url(fn (Course $record) => static::getUrl('curriculum', ['record' => $record])),
                Action::make('make_free')
                    ->label('Make Free')
                    ->icon('heroicon-o-gift')
                    ->color('success')
                    ->visible(fn (Course $record) => (float) $record->price_inr > 0)
                    ->action(function (Course $record) {
                        $record->update(['price_inr' => 0]);
                        Notification::make()->title("{$record->title} is now Free (₹0)")->success()->send();
                    }),
                Action::make('make_one_rupee')
                    ->label('Set ₹1')
                    ->icon('heroicon-o-bolt')
                    ->color('warning')
                    ->visible(fn (Course $record) => (float) $record->price_inr !== 1.0)
                    ->action(function (Course $record) {
                        $record->update(['price_inr' => 1]);
                        Notification::make()->title("{$record->title} set to ₹1")->success()->send();
                    }),
                AssignCourseAction::forCourse(fn (Action $action) => $action->getRecord()),
                RemoveCourseAccessAction::forCourse(fn (Action $action) => $action->getRecord()),
                EditAction::make(),
            ])
            ->recordUrl(fn (Course $record) => static::getUrl('curriculum', ['record' => $record]));
    }

    public static function getRelations(): array
    {
        return [StudentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFreeMockTestCourses::route('/'),
            'create' => Pages\CreateFreeMockTestCourse::route('/create'),
            'edit' => Pages\EditFreeMockTestCourse::route('/{record}/edit'),
            'curriculum' => Pages\ManageFreeCurriculum::route('/{record}/curriculum'),
        ];
    }
}
