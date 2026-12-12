<?php

namespace App\Filament\Resources\CourseResource\Pages;

use App\Enums\ContentType;
use App\Enums\TestKind;
use App\Filament\Pages\StudentPreview;
use App\Filament\Resources\CourseResource;
use App\Filament\Support\ContentForm;
use App\Models\Chapter;
use App\Models\ChapterContent;
use App\Models\CurriculumItem;
use App\Models\MockTestFolder;
use App\Models\Subject;
use App\Models\Test;
use App\Services\Courses\CourseOutline;
use App\Services\Courses\GoogleDriveFolderScanner;
use App\Services\Courses\RemotePdfDownloader;
use App\Services\Tests\TestBatchService;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * THE COURSE BUILDER: an outline of the whole course, edited in place.
 *
 *   Course
 *    ├─ Subject ── Chapter ── Content (video, live class, PDF, notes, assignment, practice test)
 *    └─ Mock test           ← sits anywhere between subjects
 *
 * Everything is a compact row. Drag the ⋮⋮ handle to reorder (contents can be dragged between chapters).
 * Adding/editing opens a slide-over. All changes save immediately via App\Services\Courses\CourseOutline.
 * The page layout is resources/views/filament/course-builder/page.blade.php.
 */
class ManageCurriculum extends Page
{
    use InteractsWithRecord;

    protected static string $resource = CourseResource::class;

    protected string $view = 'filament.course-builder.page';

    /** "New chapter" text boxes, keyed by subject id. */
    public array $newChapter = [];

    public string $newSubject = '';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return $this->getRecord()->title;
    }

    public function getBreadcrumb(): string
    {
        return 'Build course';
    }

    public function cleanChapterTitle(string $title): string
    {
        $clean = preg_replace('/^(?:Chapter\s*\d+|Ch\s*\d+|\d+)[\s:\.-]*/i', '', $title);

        return filled(trim($clean)) ? trim($clean) : $title;
    }

    protected function getViewData(): array
    {
        $entries = $this->outline()->entries($this->getRecord());

        return [
            'entries' => $entries,
            'stats' => $this->outline()->stats($entries),
            'outline' => $this->outline(),
            'contentTypes' => collect(ContentType::cases())->map(fn (ContentType $t) => ['value' => $t->value, 'label' => $t->label(), 'icon' => ContentForm::ICONS[$t->value]]),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('View as student')
                ->icon('heroicon-o-eye')
                ->color('primary')
                ->action(fn () => app(StudentPreview::class)->open($this->getRecord()->id)),
            Action::make('details')->label('Course details')->icon('heroicon-o-pencil-square')->color('gray')
                ->url(fn () => CourseResource::getUrl('edit', ['record' => $this->getRecord()])),
            Action::make('students')->label('Students')->icon('heroicon-o-user-group')->color('gray')
                ->url(fn () => CourseResource::getUrl('edit', ['record' => $this->getRecord()]).'#relation-manager'),
        ];
    }

    protected function getActions(): array
    {
        return [
            $this->contentAction(),
            $this->divideTestAction(),
            $this->mergeTestAction(),
            $this->bulkDriveImportAction(),
            $this->importChapterFolderAction(),
            $this->importSubjectFolderAction(),
            $this->importCourseFolderAction(),
            $this->importSubjectPracticeTestsAction(),
            $this->importCoursePracticeTestsAction(),
            $this->importChapterPracticeTestAction(),
            $this->subjectAction(),
            $this->chapterAction(),
            $this->mockTestAction(),
            $this->mockTestFolderAction(),
            $this->addTestToFolderAction(),
            $this->moveTestToFolderAction(),
            $this->addExistingTestsToFolderAction(),
            $this->moveContentAction(),
        ];
    }

    // ------------------------------------------------------------------
    // Modals (opened with mountAction('name', {...}) from the Blade view)
    // ------------------------------------------------------------------

    /** Add or edit one content item. arguments: chapter, type, id (when editing) */
    public function contentAction(): Action
    {
        return Action::make('content')
            ->slideOver()->modalWidth('3xl')
            ->modalHeading(fn (array $arguments) => (isset($arguments['id']) ? 'Edit ' : 'Add ').(isset($arguments['type']) ? strtolower(ContentType::tryFrom($arguments['type'])?->label() ?? 'content') : 'content'))
            ->modalSubmitActionLabel(fn (array $arguments) => isset($arguments['id']) ? 'Save changes' : 'Add to chapter')
            ->schema(fn (array $arguments) => isset($arguments['type']) && ContentType::tryFrom($arguments['type']) ? ContentForm::schema(ContentType::from($arguments['type']), $this->getRecord()->id, $arguments['id'] ?? null) : [])
            // Editing: fill with the saved values. Adding: fill() with no data so field defaults apply.
            ->mountUsing(fn (Schema $schema, array $arguments) => $schema->fill(
                isset($arguments['id']) ? $this->outline()->contentData($this->findContent($arguments['id'])) : null,
            ))
            ->action(function (array $data, array $arguments) {
                $existing = isset($arguments['id']) ? $this->findContent($arguments['id']) : null;
                $chapter = $existing?->chapter ?? $this->findChapter($arguments['chapter']);

                if ($arguments['type'] === ContentType::PracticeTest->value) {
                    // "Create a new practice test" is turned into a real test (named after the content) before saving.
                    $data['test_id'] = ContentForm::resolveTest($data, $this->getRecord()->id, TestKind::Practice, $data['title'])->id;
                }
                $this->outline()->saveContent($chapter, ContentType::from($arguments['type']), $data, $existing);

                // Handle dividing questions into parts if selected
                if ($arguments['type'] === ContentType::PracticeTest->value && ! empty($data['divide_into_batches']) && ! empty($data['batch_size'])) {
                    $test = Test::find($data['test_id']);
                    if ($test && $test->kind === TestKind::Practice) {
                        try {
                            $res = app(TestBatchService::class)->splitIntoParts($test, (int) $data['batch_size'], $chapter);
                            Notification::make()
                                ->title("Divided test into {$res['parts_created']} parts")
                                ->body("{$res['total_questions']} questions & {$res['original_duration']} min partitioned proportionally into {$res['parts_created']} parts with zero duplicate questions.")
                                ->success()
                                ->send();

                            return;
                        } catch (\Throwable $e) {
                            Notification::make()->title('Could not divide test into parts')->body($e->getMessage())->danger()->send();
                        }
                    }
                }

                // Handle merging with other test(s) if selected
                $mergeIds = (array) ($data['merge_source_test_ids'] ?? ($data['merge_source_test_id'] ?? []));
                if ($arguments['type'] === ContentType::PracticeTest->value && ! empty($data['merge_with_test']) && ! empty($mergeIds)) {
                    $test = Test::find($data['test_id']);
                    if ($test && $test->kind === TestKind::Practice) {
                        try {
                            $res = app(TestBatchService::class)->mergeTests($test, $mergeIds, $chapter);
                            Notification::make()
                                ->title('Merged tests successfully')
                                ->body("Merged {$res['sources_merged_count']} test(s) into '{$res['target_title']}' (+{$res['added_count']} questions). Total: {$res['total_questions']} questions, {$res['duration_minutes']} min.")
                                ->success()
                                ->send();

                            return;
                        } catch (\Throwable $e) {
                            Notification::make()->title('Could not merge tests')->body($e->getMessage())->danger()->send();
                        }
                    }
                }

                Notification::make()->title($existing ? 'Saved' : 'Added to “'.$chapter->title.'”')->success()->send();
            });
    }

    /** Divide a practice test into parts/batches (e.g. 100 questions into 50 + 50). arguments: id (ChapterContent id) */
    public function divideTestAction(): Action
    {
        return Action::make('divideTest')
            ->modalHeading(function (array $arguments) {
                $content = isset($arguments['id']) ? $this->findContent($arguments['id']) : null;

                return $content ? "Divide “{$content->title}” into Parts" : 'Divide Practice Test into Parts';
            })
            ->modalDescription('Split questions into consecutive parts (e.g. 50 questions per part = Part 1 & Part 2). Questions and duration are split proportionally with zero duplicate questions.')
            ->modalSubmitActionLabel('Divide into Parts')
            ->modalWidth('lg')
            ->schema([
                TextInput::make('batch_size')
                    ->label('Number of questions per part')
                    ->numeric()
                    ->minValue(1)
                    ->default(50)
                    ->required()
                    ->helperText(function (array $arguments) {
                        $content = isset($arguments['id']) ? $this->findContent($arguments['id']) : null;
                        $test = $content?->contentable;
                        if ($test instanceof Test && $test->kind === TestKind::Practice) {
                            $count = $test->questions()->count();
                            $dur = $test->duration_minutes;

                            return "Current test: {$count} questions, {$dur} min. Time and questions will be split proportionally across each part without duplicates.";
                        }

                        return 'e.g. 50';
                    }),
            ])
            ->action(function (array $data, array $arguments) {
                $content = $this->findContent($arguments['id']);
                $test = $content->contentable;
                if (! $test instanceof Test || $test->kind !== TestKind::Practice) {
                    throw new \Exception('Dividing into parts can only be applied to practice tests.');
                }

                try {
                    $res = app(TestBatchService::class)->splitIntoParts($test, (int) $data['batch_size'], $content->chapter);
                    Notification::make()
                        ->title("Successfully divided into {$res['parts_created']} parts")
                        ->body("{$res['total_questions']} questions & {$res['original_duration']} min distributed proportionally into {$res['parts_created']} parts without duplicates.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()->title('Error dividing test')->body($e->getMessage())->danger()->send();
                }
            });
    }

    /** Merge one or more practice tests into this one. arguments: id (ChapterContent id) */
    public function mergeTestAction(): Action
    {
        return Action::make('mergeTest')
            ->modalHeading(function (array $arguments) {
                $content = isset($arguments['id']) ? $this->findContent($arguments['id']) : null;

                return $content ? "Merge Practice Tests into “{$content->title}”" : 'Merge Practice Tests';
            })
            ->modalDescription('Select one or more practice tests to merge into this test. Questions and durations will be combined in order, and selected tests will be cleaned up.')
            ->modalSubmitActionLabel('Merge Selected Tests')
            ->modalWidth('lg')
            ->schema([
                Select::make('source_test_ids')
                    ->label('Select practice tests to merge into this one')
                    ->placeholder('Choose practice tests (can select multiple)')
                    ->multiple()
                    ->options(function (array $arguments) {
                        $content = isset($arguments['id']) ? $this->findContent($arguments['id']) : null;
                        $currentTestId = $content?->contentable_id;

                        return Test::where('course_id', $this->getRecord()->id)
                            ->where('kind', TestKind::Practice)
                            ->when($currentTestId, fn ($q) => $q->where('id', '!=', $currentTestId))
                            ->withCount('questions')
                            ->orderBy('title')
                            ->get()
                            ->mapWithKeys(fn (Test $t) => [$t->id => "{$t->title} ({$t->questions_count} questions · {$t->duration_minutes} min)"])
                            ->toArray();
                    })
                    ->searchable()
                    ->preload()
                    ->required()
                    ->helperText('You can select multiple tests (e.g. Part 2, Part 3, Part 4) to merge them all together in one step.'),
            ])
            ->action(function (array $data, array $arguments) {
                $content = $this->findContent($arguments['id']);
                $targetTest = $content->contentable;
                $sourceIds = (array) ($data['source_test_ids'] ?? []);

                if (! $targetTest instanceof Test || $targetTest->kind !== TestKind::Practice) {
                    throw new \Exception('Merging can only be applied to practice tests.');
                }

                try {
                    $res = app(TestBatchService::class)->mergeTests($targetTest, $sourceIds, $content->chapter);
                    Notification::make()
                        ->title('Successfully merged tests')
                        ->body("Merged {$res['sources_merged_count']} test(s) into '{$res['target_title']}' (+{$res['added_count']} questions). Total: {$res['total_questions']} questions, {$res['duration_minutes']} min.")
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()->title('Error merging tests')->body($e->getMessage())->danger()->send();
                }
            });
    }

    /** Bulk import multiple PDFs from Google Drive / direct links into a chapter. arguments: chapter */
    public function bulkDriveImportAction(): Action
    {
        return Action::make('bulkDriveImport')
            ->modalHeading('Bulk Import PDFs from Google Drive / Links')
            ->modalDescription('Paste one or more shared Google Drive links, folder links, or direct PDF URLs (one per line). The server downloads each file directly and adds them to this chapter.')
            ->modalSubmitActionLabel('Start Download & Import')
            ->modalWidth('2xl')
            ->schema([
                Textarea::make('urls')
                    ->label('Google Drive Links or PDF URLs (one per line)')
                    ->placeholder("https://drive.google.com/drive/folders/... (folder links automatically expand)\nhttps://drive.google.com/file/d/...\nCustom Title | https://drive.google.com/file/d/...")
                    ->rows(8)
                    ->required()
                    ->helperText('Make sure Google Drive files and folders have General Access set to "Anyone with the link can view". Folder links will automatically expand and download all PDFs inside them.'),
            ])
            ->action(function (array $data, array $arguments) {
                if (empty($arguments['chapter'])) {
                    throw new \Exception('No chapter specified.');
                }
                $chapter = $this->findChapter((int) $arguments['chapter']);
                $lines = preg_split('/[\r\n]+/', trim($data['urls']));
                $count = 0;
                $errors = [];

                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) {
                        continue;
                    }

                    $customTitle = null;
                    $url = $line;
                    if (str_contains($line, '|')) {
                        [$customTitle, $url] = array_map('trim', explode('|', $line, 2));
                    }

                    // Auto-detect and expand Google Drive folder links!
                    if (GoogleDriveFolderScanner::isFolderUrl($url)) {
                        try {
                            $res = GoogleDriveFolderScanner::importIntoChapter($chapter, $url, $this->outline(), true);
                            $count += $res['imported'];
                            if (! empty($res['errors'])) {
                                $errors = array_merge($errors, $res['errors']);
                            }
                        } catch (\Throwable $e) {
                            $errors[] = Str::limit($url, 45).': '.$e->getMessage();
                        }
                        continue;
                    }

                    try {
                        $downloaded = RemotePdfDownloader::download($url);
                        $title = filled($customTitle) ? $customTitle : $downloaded['title'];

                        $this->outline()->saveContent($chapter, ContentType::Pdf, [
                            'title' => $title,
                            'file' => $downloaded['file_path'],
                        ]);
                        $count++;
                    } catch (\Throwable $e) {
                        $errors[] = Str::limit($url, 45).': '.$e->getMessage();
                    }
                }

                if ($count > 0) {
                    Notification::make()->title("Imported {$count} PDF(s) into “{$chapter->title}”")->success()->send();
                }
                if (! empty($errors)) {
                    Notification::make()->title('Some files could not be imported')->body(implode("\n", array_slice($errors, 0, 5)))->warning()->persistent()->send();
                }
            });
    }

    /** Import a Google Drive folder directly into a specific Chapter with file selection. arguments: chapter */
    public function importChapterFolderAction(): Action
    {
        return Action::make('importChapterFolder')
            ->modalHeading(function (array $arguments) {
                if (empty($arguments['chapter'])) {
                    return 'Import Google Drive Folder';
                }
                try {
                    return 'Import Google Drive Folder into “'.$this->findChapter((int) $arguments['chapter'])->title.'”';
                } catch (\Throwable) {
                    return 'Import Google Drive Folder';
                }
            })
            ->modalDescription('Paste a Google Drive folder link. The system will scan the folder and let you choose exactly which PDFs to download into this chapter.')
            ->modalSubmitActionLabel('Start Download & Import')
            ->modalWidth('2xl')
            ->schema([
                TextInput::make('folder_url')
                    ->label('Google Drive Folder Link')
                    ->placeholder('https://drive.google.com/drive/folders/...')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($set, ?string $state) {
                        if (empty($state) || ! GoogleDriveFolderScanner::isFolderUrl($state)) {
                            $set('selected_files', []);
                            return;
                        }
                        try {
                            $files = GoogleDriveFolderScanner::getFilesList($state);
                            $set('selected_files', collect($files)->pluck('id')->toArray());
                        } catch (\Throwable) {
                            $set('selected_files', []);
                        }
                    })
                    ->helperText('Paste folder link and click outside to load files. General Access must be "Anyone with the link can view".'),

                CheckboxList::make('selected_files')
                    ->label('Choose PDFs to Import')
                    ->bulkToggleable()
                    ->options(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $files = GoogleDriveFolderScanner::getFilesList($url);
                            return collect($files)->mapWithKeys(function ($f) {
                                $sub = $f['subfolder'] !== 'Root Folder' ? " [{$f['subfolder']}]" : '';
                                return [$f['id'] => "{$f['name']}{$sub}"];
                            })->toArray();
                        } catch (\Throwable $e) {
                            return ['error' => 'Could not read folder: ' . $e->getMessage()];
                        }
                    })
                    ->default(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $files = GoogleDriveFolderScanner::getFilesList($url);
                            return collect($files)->pluck('id')->toArray();
                        } catch (\Throwable) {
                            return [];
                        }
                    })
                    ->visible(fn ($get) => filled($get('folder_url')))
                    ->helperText('All files found are checked by default. Uncheck any files you do not want to download.'),
            ])
            ->action(function (array $data, array $arguments) {
                if (empty($arguments['chapter'])) {
                    throw new \Exception('No chapter specified.');
                }
                $chapter = $this->findChapter((int) $arguments['chapter']);
                try {
                    $selectedIds = ! empty($data['selected_files']) ? array_values(array_filter($data['selected_files'], fn ($id) => $id !== 'error')) : null;
                    $res = GoogleDriveFolderScanner::importIntoChapter(
                        $chapter,
                        $data['folder_url'],
                        $this->outline(),
                        $selectedIds
                    );

                    Notification::make()
                        ->title("Imported {$res['imported']} PDF(s) into “{$chapter->title}”")
                        ->body("Downloaded from folder “{$res['folder_title']}”.")
                        ->success()
                        ->send();

                    if (! empty($res['errors'])) {
                        Notification::make()
                            ->title("Some files had warnings ({$res['skipped']} skipped)")
                            ->body(implode("\n", array_slice($res['errors'], 0, 5)))
                            ->warning()
                            ->persistent()
                            ->send();
                    }
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Folder import failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    /** Import an entire Google Drive folder structure into a Subject with automated 1-19 chapter arrangement. arguments: subject */
    public function importSubjectFolderAction(): Action
    {
        return Action::make('importSubjectFolder')
            ->modalHeading(function (array $arguments) {
                if (empty($arguments['subject'])) {
                    return 'Import Drive Folder into Subject';
                }
                try {
                    return 'Import Drive Folder into “'.$this->findSubject((int) $arguments['subject'])->title.'”';
                } catch (\Throwable) {
                    return 'Import Drive Folder into Subject';
                }
            })
            ->modalDescription('Paste a Google Drive folder link (e.g. containing 19 chapter subfolders). The algorithm automatically arranges chapters 1 to 19, renames them cleanly, organizes materials, and downloads all PDFs.')
            ->modalSubmitActionLabel('Build & Download Curriculum')
            ->modalWidth('2xl')
            ->schema([
                TextInput::make('folder_url')
                    ->label('Google Drive Folder Link')
                    ->placeholder('https://drive.google.com/drive/folders/...')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($set, ?string $state) {
                        if (empty($state) || ! GoogleDriveFolderScanner::isFolderUrl($state)) {
                            $set('selected_chapters', []);
                            return;
                        }
                        try {
                            $chapters = GoogleDriveFolderScanner::getChaptersList($state);
                            $set('selected_chapters', collect($chapters)->pluck('id')->toArray());
                        } catch (\Throwable) {
                            $set('selected_chapters', []);
                        }
                    })
                    ->helperText('Paste link and click outside to scan. General Access must be "Anyone with the link can view".'),

                CheckboxList::make('selected_chapters')
                    ->label('Detected Chapters (Auto-Arranged 1 to 19 in Numerical Order)')
                    ->bulkToggleable()
                    ->options(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $chapters = GoogleDriveFolderScanner::getChaptersList($url);
                            return collect($chapters)->mapWithKeys(fn ($c) => [$c['id'] => $c['display_name']])->toArray();
                        } catch (\Throwable $e) {
                            return ['error' => 'Could not read folder: ' . $e->getMessage()];
                        }
                    })
                    ->default(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $chapters = GoogleDriveFolderScanner::getChaptersList($url);
                            return collect($chapters)->pluck('id')->toArray();
                        } catch (\Throwable) {
                            return [];
                        }
                    })
                    ->visible(fn ($get) => filled($get('folder_url')))
                    ->helperText('All detected chapters are sorted 1 to 19 and selected by default. The algorithm automatically cleans names and orders materials (Notes first, Practice tests second, Interview questions third).'),

                TextInput::make('fallback_chapter_title')
                    ->label('Default Chapter Name (Optional)')
                    ->placeholder('Leave blank to use the Google Drive folder name')
                    ->helperText('Only used if the folder directly contains loose PDFs without subfolders.')
                    ->visible(fn ($get) => filled($get('folder_url'))),
            ])
            ->action(function (array $data, array $arguments) {
                if (empty($arguments['subject'])) {
                    throw new \Exception('No subject specified.');
                }
                $subject = $this->findSubject((int) $arguments['subject']);
                try {
                    $selectedChapters = ! empty($data['selected_chapters']) ? array_values(array_filter($data['selected_chapters'], fn ($id) => $id !== 'error')) : null;
                    $res = GoogleDriveFolderScanner::importIntoSubject(
                        $subject,
                        $data['folder_url'],
                        $this->outline(),
                        $selectedChapters,
                        filled($data['fallback_chapter_title'] ?? null) ? $data['fallback_chapter_title'] : null
                    );

                    Notification::make()
                        ->title("Curriculum Built: {$res['files_imported']} file(s) across {$res['chapters_created']} chapter(s)")
                        ->body("Auto-arranged and imported from “{$res['folder_title']}” into subject “{$subject->title}”.")
                        ->success()
                        ->persistent()
                        ->send();

                    if (! empty($res['errors'])) {
                        Notification::make()
                            ->title('Some files could not be imported')
                            ->body(implode("\n", array_slice($res['errors'], 0, 5)))
                            ->warning()
                            ->persistent()
                            ->send();
                    }
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Folder import failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    /** Import a Google Drive folder as a brand new Subject in this course. */
    public function importCourseFolderAction(): Action
    {
        return Action::make('importCourseFolder')
            ->modalHeading('Import Google Drive Folder as New Subject')
            ->modalDescription('Paste a Google Drive folder link (e.g. "Chemistry Material"). The algorithm will create a new Subject, auto-arrange all 19 chapters in order, and download all PDFs automatically.')
            ->modalSubmitActionLabel('Import New Subject')
            ->modalWidth('2xl')
            ->schema([
                TextInput::make('folder_url')
                    ->label('Google Drive Folder Link')
                    ->placeholder('https://drive.google.com/drive/folders/...')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($set, ?string $state) {
                        if (empty($state) || ! GoogleDriveFolderScanner::isFolderUrl($state)) {
                            $set('selected_chapters', []);
                            return;
                        }
                        try {
                            $chapters = GoogleDriveFolderScanner::getChaptersList($state);
                            $set('selected_chapters', collect($chapters)->pluck('id')->toArray());
                        } catch (\Throwable) {
                            $set('selected_chapters', []);
                        }
                    })
                    ->helperText('Paste link and click outside to scan. General Access must be "Anyone with the link can view".'),

                TextInput::make('subject_title')
                    ->label('Subject Name (Optional)')
                    ->placeholder('Leave empty to use the Google Drive folder name')
                    ->helperText('If left blank, the Subject will be named after the Google Drive folder.'),

                CheckboxList::make('selected_chapters')
                    ->label('Detected Chapters (Auto-Arranged 1 to 19 in Numerical Order)')
                    ->bulkToggleable()
                    ->options(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $chapters = GoogleDriveFolderScanner::getChaptersList($url);
                            return collect($chapters)->mapWithKeys(fn ($c) => [$c['id'] => $c['display_name']])->toArray();
                        } catch (\Throwable $e) {
                            return ['error' => 'Could not read folder: ' . $e->getMessage()];
                        }
                    })
                    ->default(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $chapters = GoogleDriveFolderScanner::getChaptersList($url);
                            return collect($chapters)->pluck('id')->toArray();
                        } catch (\Throwable) {
                            return [];
                        }
                    })
                    ->visible(fn ($get) => filled($get('folder_url')))
                    ->helperText('All detected chapters are sorted 1 to 19 and selected by default.'),
            ])
            ->action(function (array $data) {
                try {
                    $scanned = GoogleDriveFolderScanner::scanFolder($data['folder_url'], false);
                    $subjectTitle = filled($data['subject_title'] ?? null) ? trim($data['subject_title']) : $scanned['title'];

                    $subject = $this->outline()->addSubject($this->getRecord(), $subjectTitle);

                    $selectedChapters = ! empty($data['selected_chapters']) ? array_values(array_filter($data['selected_chapters'], fn ($id) => $id !== 'error')) : null;
                    $res = GoogleDriveFolderScanner::importIntoSubject(
                        $subject,
                        $data['folder_url'],
                        $this->outline(),
                        $selectedChapters
                    );

                    Notification::make()
                        ->title("Created Subject “{$subject->title}” with {$res['files_imported']} file(s)")
                        ->body("Auto-arranged {$res['chapters_created']} chapter(s) from “{$res['folder_title']}”.")
                        ->success()
                        ->persistent()
                        ->send();

                    if (! empty($res['errors'])) {
                        Notification::make()
                            ->title('Some files could not be imported')
                            ->body(implode("\n", array_slice($res['errors'], 0, 5)))
                            ->warning()
                            ->persistent()
                            ->send();
                    }
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Folder import failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    /** Bulk import practice test PDFs from Google Drive into a Subject's chapters. arguments: subject */
    public function importSubjectPracticeTestsAction(): Action
    {
        return Action::make('importSubjectPracticeTests')
            ->modalHeading(function (array $arguments) {
                if (empty($arguments['subject'])) {
                    return 'Bulk Import Practice Tests from Google Drive';
                }
                try {
                    return 'Bulk Import Practice Tests into “'.$this->findSubject((int) $arguments['subject'])->title.'”';
                } catch (\Throwable) {
                    return 'Bulk Import Practice Tests into Subject';
                }
            })
            ->modalDescription('Paste a Google Drive folder link containing chapter practice tests (either a subject folder with 19 chapter subfolders, or a folder of practice test PDFs). The algorithm auto-detects practice test PDFs, matches each test to its chapter, downloads them, creates the online practice tests, and automatically extracts questions.')
            ->modalSubmitActionLabel('Import & Extract Practice Tests')
            ->modalWidth('2xl')
            ->schema([
                TextInput::make('folder_url')
                    ->label('Google Drive Folder Link')
                    ->placeholder('https://drive.google.com/drive/folders/...')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($set, ?string $state) {
                        if (empty($state) || ! GoogleDriveFolderScanner::isFolderUrl($state)) {
                            $set('selected_tests', []);
                            return;
                        }
                        try {
                            $tests = GoogleDriveFolderScanner::getPracticeTestsList($state);
                            $set('selected_tests', collect($tests)->pluck('id')->toArray());
                        } catch (\Throwable) {
                            $set('selected_tests', []);
                        }
                    })
                    ->helperText('Paste folder link and click outside to scan. General Access must be "Anyone with the link can view".'),

                CheckboxList::make('selected_tests')
                    ->label('Detected Practice Tests (Auto-Matched to Chapters)')
                    ->bulkToggleable()
                    ->options(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $tests = GoogleDriveFolderScanner::getPracticeTestsList($url);
                            if (empty($tests)) {
                                return ['none' => 'No practice test files detected. Make sure PDFs contain "Practice Test" or are inside chapter subfolders.'];
                            }
                            return collect($tests)->mapWithKeys(fn ($t) => [$t['id'] => $t['display']])->toArray();
                        } catch (\Throwable $e) {
                            return ['error' => 'Could not read folder: ' . $e->getMessage()];
                        }
                    })
                    ->default(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $tests = GoogleDriveFolderScanner::getPracticeTestsList($url);
                            return collect($tests)->pluck('id')->toArray();
                        } catch (\Throwable) {
                            return [];
                        }
                    })
                    ->visible(fn ($get) => filled($get('folder_url')))
                    ->helperText('All detected practice tests are auto-matched to chapters (1 to 19) and selected by default.'),

                Toggle::make('auto_parse_questions')
                    ->label('Automatically extract questions from PDFs into online tests')
                    ->default(true)
                    ->helperText('Reads questions and options directly from the PDF so students can take the test interactively on the LMS.')
                    ->visible(fn ($get) => filled($get('folder_url'))),

                \Filament\Schemas\Components\Group::make([
                    TextInput::make('duration_minutes')->label('Duration (min)')->numeric()->default(90)->minValue(1)->required(),
                    TextInput::make('marks_correct')->label('Marks correct')->numeric()->default(2)->required(),
                    TextInput::make('marks_wrong')->label('Marks wrong (-ve)')->numeric()->step(0.25)->default(0.25)->required(),
                ])->columns(3)->visible(fn ($get) => filled($get('folder_url'))),
            ])
            ->action(function (array $data, array $arguments) {
                if (empty($arguments['subject'])) {
                    throw new \Exception('No subject specified.');
                }
                $subject = $this->findSubject((int) $arguments['subject']);
                try {
                    $selectedTests = ! empty($data['selected_tests']) ? array_values(array_filter($data['selected_tests'], fn ($id) => ! in_array($id, ['error', 'none'], true))) : null;

                    $res = GoogleDriveFolderScanner::importPracticeTestsIntoSubject(
                        $subject,
                        $data['folder_url'],
                        $this->outline(),
                        $selectedTests,
                        [
                            'duration_minutes'     => $data['duration_minutes'] ?? 90,
                            'marks_correct'        => $data['marks_correct'] ?? 2,
                            'marks_wrong'          => $data['marks_wrong'] ?? 0.25,
                            'auto_parse_questions' => (bool) ($data['auto_parse_questions'] ?? true),
                        ]
                    );

                    $successCount = $res['tests_processed'] - count($res['errors']);
                    if ($successCount > 0) {
                        $msg = "✓ Imported {$successCount} Practice Test(s)";
                        $body = "Organized into “{$subject->title}”.";
                        if ($res['questions_extracted'] > 0) {
                            $body .= " {$res['questions_extracted']} questions extracted into interactive tests.";
                        }
                        Notification::make()
                            ->title($msg)
                            ->body($body)
                            ->success()
                            ->send();
                    }

                    if (! empty($res['errors'])) {
                        $errCount = count($res['errors']);
                        $sample = array_slice($res['errors'], 0, 3);
                        $errBody = "• " . implode("\n• ", $sample);
                        if ($errCount > 3) {
                            $errBody .= "\n...and " . ($errCount - 3) . " more.";
                        }

                        Notification::make()
                            ->title("Notice: {$errCount} item(s) skipped")
                            ->body($errBody)
                            ->warning()
                            ->send();
                    }
                } catch (\Throwable $e) {
                    $rawMsg = $e->getMessage();
                    $clean = str_contains($rawMsg, 'SQLSTATE') ? 'Database structure error. Please try again.' : Str::limit($rawMsg, 100);
                    Notification::make()
                        ->title('Import failed')
                        ->body($clean)
                        ->danger()
                        ->send();
                }
            });
    }

    /** Bulk import practice test PDFs from Google Drive into any subject of this course. */
    public function importCoursePracticeTestsAction(): Action
    {
        return Action::make('importCoursePracticeTests')
            ->modalHeading('Bulk Import Practice Tests from Google Drive')
            ->modalDescription('Paste a Google Drive folder link containing chapter practice tests. Choose the target subject; the algorithm will auto-detect practice test PDFs, match them to chapters, download them, create the online tests, and extract questions.')
            ->modalSubmitActionLabel('Import & Extract Practice Tests')
            ->modalWidth('2xl')
            ->schema([
                Select::make('subject_id')
                    ->label('Target Subject')
                    ->options(fn () => $this->getRecord()->subjects()->orderBy('id')->pluck('title', 'id'))
                    ->required()
                    ->searchable()
                    ->preload()
                    ->helperText('Select the subject whose chapters correspond to these practice tests.'),

                TextInput::make('folder_url')
                    ->label('Google Drive Folder Link')
                    ->placeholder('https://drive.google.com/drive/folders/...')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($set, ?string $state) {
                        if (empty($state) || ! GoogleDriveFolderScanner::isFolderUrl($state)) {
                            $set('selected_tests', []);
                            return;
                        }
                        try {
                            $tests = GoogleDriveFolderScanner::getPracticeTestsList($state);
                            $set('selected_tests', collect($tests)->pluck('id')->toArray());
                        } catch (\Throwable) {
                            $set('selected_tests', []);
                        }
                    })
                    ->helperText('Paste folder link and click outside to scan.'),

                CheckboxList::make('selected_tests')
                    ->label('Detected Practice Tests (Auto-Matched to Chapters)')
                    ->bulkToggleable()
                    ->options(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $tests = GoogleDriveFolderScanner::getPracticeTestsList($url);
                            if (empty($tests)) {
                                return ['none' => 'No practice test files detected. Make sure PDFs contain "Practice Test" or are inside chapter subfolders.'];
                            }
                            return collect($tests)->mapWithKeys(fn ($t) => [$t['id'] => $t['display']])->toArray();
                        } catch (\Throwable $e) {
                            return ['error' => 'Could not read folder: ' . $e->getMessage()];
                        }
                    })
                    ->default(function ($get) {
                        $url = $get('folder_url');
                        if (empty($url) || ! GoogleDriveFolderScanner::isFolderUrl($url)) {
                            return [];
                        }
                        try {
                            $tests = GoogleDriveFolderScanner::getPracticeTestsList($url);
                            return collect($tests)->pluck('id')->toArray();
                        } catch (\Throwable) {
                            return [];
                        }
                    })
                    ->visible(fn ($get) => filled($get('folder_url'))),

                Toggle::make('auto_parse_questions')
                    ->label('Automatically extract questions from PDFs into online tests')
                    ->default(true)
                    ->helperText('Reads questions and options directly from the PDF so students can take the test interactively on the LMS.')
                    ->visible(fn ($get) => filled($get('folder_url'))),

                \Filament\Schemas\Components\Group::make([
                    TextInput::make('duration_minutes')->label('Duration (min)')->numeric()->default(90)->minValue(1)->required(),
                    TextInput::make('marks_correct')->label('Marks correct')->numeric()->default(2)->required(),
                    TextInput::make('marks_wrong')->label('Marks wrong (-ve)')->numeric()->step(0.25)->default(0.25)->required(),
                ])->columns(3)->visible(fn ($get) => filled($get('folder_url'))),
            ])
            ->action(function (array $data) {
                if (empty($data['subject_id'])) {
                    throw new \Exception('No subject selected.');
                }
                $subject = $this->findSubject((int) $data['subject_id']);
                try {
                    $selectedTests = ! empty($data['selected_tests']) ? array_values(array_filter($data['selected_tests'], fn ($id) => ! in_array($id, ['error', 'none'], true))) : null;

                    $res = GoogleDriveFolderScanner::importPracticeTestsIntoSubject(
                        $subject,
                        $data['folder_url'],
                        $this->outline(),
                        $selectedTests,
                        [
                            'duration_minutes'     => $data['duration_minutes'] ?? 90,
                            'marks_correct'        => $data['marks_correct'] ?? 2,
                            'marks_wrong'          => $data['marks_wrong'] ?? 0.25,
                            'auto_parse_questions' => (bool) ($data['auto_parse_questions'] ?? true),
                        ]
                    );

                    $successCount = $res['tests_processed'] - count($res['errors']);
                    if ($successCount > 0) {
                        $msg = "✓ Imported {$successCount} Practice Test(s)";
                        $body = "Organized into “{$subject->title}”.";
                        if ($res['questions_extracted'] > 0) {
                            $body .= " {$res['questions_extracted']} questions extracted into interactive tests.";
                        }
                        Notification::make()
                            ->title($msg)
                            ->body($body)
                            ->success()
                            ->send();
                    }

                    if (! empty($res['errors'])) {
                        $errCount = count($res['errors']);
                        $sample = array_slice($res['errors'], 0, 3);
                        $errBody = "• " . implode("\n• ", $sample);
                        if ($errCount > 3) {
                            $errBody .= "\n...and " . ($errCount - 3) . " more.";
                        }

                        Notification::make()
                            ->title("Notice: {$errCount} item(s) skipped")
                            ->body($errBody)
                            ->warning()
                            ->send();
                    }
                } catch (\Throwable $e) {
                    $rawMsg = $e->getMessage();
                    $clean = str_contains($rawMsg, 'SQLSTATE') ? 'Database structure error. Please try again.' : Str::limit($rawMsg, 100);
                    Notification::make()
                        ->title('Import failed')
                        ->body($clean)
                        ->danger()
                        ->send();
                }
            });
    }

    /** Import a single practice test from Google Drive directly into a chapter. arguments: chapter */
    public function importChapterPracticeTestAction(): Action
    {
        return Action::make('importChapterPracticeTest')
            ->modalHeading(function (array $arguments) {
                if (empty($arguments['chapter'])) {
                    return 'Import Practice Test from Google Drive';
                }
                try {
                    return 'Import Practice Test into “'.$this->findChapter((int) $arguments['chapter'])->title.'”';
                } catch (\Throwable) {
                    return 'Import Practice Test into Chapter';
                }
            })
            ->modalDescription('Paste a Google Drive link to a Practice Test PDF (or chapter folder). The algorithm downloads the PDF, creates the online practice test, attaches it to this chapter, and extracts questions.')
            ->modalSubmitActionLabel('Import Practice Test')
            ->modalWidth('xl')
            ->schema([
                TextInput::make('file_or_folder_url')
                    ->label('Google Drive Link (PDF file or folder)')
                    ->placeholder('https://drive.google.com/file/d/... or folder link')
                    ->required()
                    ->helperText('Direct file link or chapter folder link. General access must be "Anyone with the link can view".'),

                Toggle::make('auto_parse_questions')
                    ->label('Automatically extract questions from PDF into online test')
                    ->default(true)
                    ->helperText('Reads questions and options directly from the PDF.'),

                \Filament\Schemas\Components\Group::make([
                    TextInput::make('duration_minutes')->label('Duration (min)')->numeric()->default(90)->minValue(1)->required(),
                    TextInput::make('marks_correct')->label('Marks correct')->numeric()->default(2)->required(),
                    TextInput::make('marks_wrong')->label('Marks wrong (-ve)')->numeric()->step(0.25)->default(0.25)->required(),
                ])->columns(3),
            ])
            ->action(function (array $data, array $arguments) {
                if (empty($arguments['chapter'])) {
                    throw new \Exception('No chapter specified.');
                }
                $chapter = $this->findChapter((int) $arguments['chapter']);
                try {
                    $res = GoogleDriveFolderScanner::importPracticeTestIntoChapter(
                        $chapter,
                        $data['file_or_folder_url'],
                        $this->outline(),
                        [
                            'duration_minutes'     => $data['duration_minutes'] ?? 90,
                            'marks_correct'        => $data['marks_correct'] ?? 2,
                            'marks_wrong'          => $data['marks_wrong'] ?? 0.25,
                            'auto_parse_questions' => (bool) ($data['auto_parse_questions'] ?? true),
                        ]
                    );

                    $msg = "Practice Test “{$res['test_title']}” created";
                    if ($res['questions_extracted'] > 0) {
                        $msg .= " with {$res['questions_extracted']} questions extracted";
                    }

                    Notification::make()
                        ->title($msg)
                        ->body("Attached to chapter “{$chapter->title}”. Students can take it online.")
                        ->success()
                        ->persistent()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Practice test import failed')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    /** Edit a subject's name/description. arguments: id */
    public function subjectAction(): Action
    {
        return Action::make('subject')->modalHeading('Edit subject')->modalWidth('lg')
            ->schema([
                TextInput::make('title')->label('Subject name')->required()->maxLength(150)->autofocus(),
                Textarea::make('description')->rows(3),
            ])
            ->fillForm(fn (array $arguments) => isset($arguments['id']) ? $this->findSubject((int) $arguments['id'])->only(['title', 'description']) : [])
            ->action(fn (array $data, array $arguments) => isset($arguments['id']) ? $this->outline()->updateSubject($this->findSubject((int) $arguments['id']), $data) : null);
    }

    /** Rename a chapter. arguments: id */
    public function chapterAction(): Action
    {
        return Action::make('chapter')->modalHeading('Rename chapter')->modalWidth('lg')
            ->schema([TextInput::make('title')->label('Chapter name')->required()->maxLength(150)->autofocus()])
            ->fillForm(fn (array $arguments) => isset($arguments['id']) ? ['title' => $this->findChapter((int) $arguments['id'])->title] : [])
            ->action(fn (array $data, array $arguments) => isset($arguments['id']) ? $this->outline()->renameChapter($this->findChapter((int) $arguments['id']), $data['title']) : null);
    }

    /**
     * Put a mock test on the course page (between subjects) or inside a subject (between chapters).
     * arguments: after (entry id to insert after), or subject (+ afterChapter) to place it between chapters.
     */
    public function mockTestAction(): Action
    {
        $courseId = $this->getRecord()->id;

        return Action::make('mockTest')
            ->modalHeading(fn (array $arguments) => isset($arguments['subject']) ? 'Add a mock test to “'.$this->findSubject($arguments['subject'])->title.'”' : 'Add a mock test to this course')
            ->modalWidth('2xl')->modalSubmitActionLabel(fn (array $arguments) => isset($arguments['subject']) ? 'Add here' : 'Add to course')
            ->schema(ContentForm::testPicker($courseId, TestKind::Mock))
            ->action(function (array $data, array $arguments) use ($courseId) {
                $test = ContentForm::resolveTest($data, $courseId, TestKind::Mock);
                $created = ($data['mode'] ?? 'existing') === 'new';
                $hint = $created ? ' Now add its questions with “Manage questions”.' : '';

                if (isset($arguments['subject'])) {
                    $this->outline()->addMockTestToSubject($this->findSubject($arguments['subject']), $test, $arguments['afterChapter'] ?? null);
                    Notification::make()->title('Mock test added between the chapters.'.$hint)->success()->send();

                    return;
                }

                $this->outline()->addMockTest($this->getRecord(), $test, $arguments['after'] ?? null);
                Notification::make()->title('Mock test added to the course.'.$hint)->success()->send();
            });
    }

    /** Move a content item to another chapter. arguments: id */
    public function moveContentAction(): Action
    {
        return Action::make('moveContent')->modalHeading('Move to another chapter')->modalWidth('lg')->modalSubmitActionLabel('Move')
            ->schema([
                Select::make('chapter_id')->label('Move to')->required()->searchable()
                    ->options(fn () => Chapter::whereIn('subject_id', $this->getRecord()->subjects()->pluck('id'))->with('subject')->get()
                        ->mapWithKeys(fn ($c) => [$c->id => "{$c->subject->title} → {$c->title}"])),
            ])
            ->action(fn (array $data, array $arguments) => $this->outline()->moveContent($this->findContent($arguments['id']), $this->findChapter($data['chapter_id'])));
    }

    public function mockTestFolderAction(): Action
    {
        return Action::make('mockTestFolder')
            ->modalHeading(fn (array $arguments) => isset($arguments['id']) ? 'Edit Mock Test Folder' : 'Create Mock Test Folder')
            ->modalDescription('Organize mock tests into named folders (e.g. “Maths Mock Tests”, “Full Length Mock Tests”) so students can view them neatly grouped.')
            ->modalWidth('lg')
            ->modalSubmitActionLabel(fn (array $arguments) => isset($arguments['id']) ? 'Save Folder' : 'Create Folder')
            ->schema([
                TextInput::make('title')
                    ->label('Folder Title')
                    ->placeholder('e.g. Maths Mock Tests, Physics Tests, Full Length Mock Series')
                    ->required()
                    ->maxLength(150)
                    ->autofocus(),
                Textarea::make('description')
                    ->label('Folder Description (Optional)')
                    ->placeholder('Brief note for students about what tests this folder contains')
                    ->rows(2),
            ])
            ->fillForm(fn (array $arguments) => isset($arguments['id']) ? $this->findMockTestFolder((int) $arguments['id'])->only(['title', 'description']) : [])
            ->action(function (array $data, array $arguments) {
                if (isset($arguments['id'])) {
                    $this->outline()->updateMockTestFolder($this->findMockTestFolder((int) $arguments['id']), $data);
                    Notification::make()->title('Mock test folder updated')->success()->send();

                    return;
                }
                $folder = $this->outline()->addMockTestFolder($this->getRecord(), $data['title'], $data['description'] ?? null, $arguments['after'] ?? null);
                Notification::make()->title("Folder “{$folder->title}” created. You can now add mock tests into it.")->success()->send();
            });
    }

    public function addTestToFolderAction(): Action
    {
        $courseId = $this->getRecord()->id;

        return Action::make('addTestToFolder')
            ->modalHeading(function (array $arguments) {
                $folder = isset($arguments['folder']) ? $this->findMockTestFolder((int) $arguments['folder']) : null;

                return $folder ? "Add Mock Test to “{$folder->title}”" : 'Add Mock Test to Folder';
            })
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Add to Folder')
            ->schema(ContentForm::testPicker($courseId, TestKind::Mock))
            ->action(function (array $data, array $arguments) use ($courseId) {
                if (empty($arguments['folder'])) {
                    throw new \Exception('No folder specified.');
                }
                $folder = $this->findMockTestFolder((int) $arguments['folder']);
                $test = ContentForm::resolveTest($data, $courseId, TestKind::Mock);
                $this->outline()->addTestToFolder($folder, $test);
                Notification::make()->title("Added “{$test->title}” to “{$folder->title}”")->success()->send();
            });
    }

    public function moveTestToFolderAction(): Action
    {
        $course = $this->getRecord();

        return Action::make('moveTestToFolder')
            ->modalHeading('Move Mock Test to Folder')
            ->modalDescription('Choose which folder this mock test should be placed in, or select None to keep it standalone.')
            ->modalSubmitActionLabel('Move Test')
            ->schema([
                Select::make('folder_id')
                    ->label('Destination Folder')
                    ->options(function () use ($course) {
                        $folders = MockTestFolder::where('course_id', $course->id)->pluck('title', 'id')->all();
                        return [
                            0 => '— Standalone (On Course Page, Outside Folders) —',
                            ...$folders,
                        ];
                    })
                    ->default(function (array $arguments) {
                        if (! empty($arguments['testId'])) {
                            $test = Test::find((int) $arguments['testId']);
                            return $test?->mock_test_folder_id ?? 0;
                        }
                        return 0;
                    })
                    ->required(),
            ])
            ->action(function (array $data, array $arguments) use ($course) {
                $testId = (int) ($arguments['testId'] ?? 0);
                $test = Test::where('course_id', $course->id)->findOrFail($testId);
                $targetFolderId = (int) ($data['folder_id'] ?? 0);

                if ($targetFolderId > 0) {
                    $folder = $this->findMockTestFolder($targetFolderId);
                    $this->outline()->addTestToFolder($folder, $test);
                    Notification::make()->title("Moved “{$test->title}” into “{$folder->title}”")->success()->send();
                } else {
                    $this->outline()->removeTestFromFolder($test);
                    Notification::make()->title("Moved “{$test->title}” to standalone course list")->success()->send();
                }
            });
    }

    public function addExistingTestsToFolderAction(): Action
    {
        $course = $this->getRecord();

        return Action::make('addExistingTestsToFolder')
            ->modalHeading(function (array $arguments) {
                $folder = isset($arguments['folder']) ? $this->findMockTestFolder((int) $arguments['folder']) : null;
                return $folder ? "Select Mock Tests to Put in “{$folder->title}”" : 'Add Mock Tests to Folder';
            })
            ->modalDescription('Select one or more mock tests from this course to move them directly into this folder.')
            ->modalSubmitActionLabel('Move Selected Tests into Folder')
            ->schema([
                Select::make('test_ids')
                    ->label('Select Mock Tests')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->options(function (array $arguments) use ($course) {
                        $folderId = (int) ($arguments['folder'] ?? 0);
                        return Test::where('course_id', $course->id)
                            ->where('kind', TestKind::Mock)
                            ->where(function ($q) use ($folderId) {
                                $q->whereNull('mock_test_folder_id')
                                  ->orWhere('mock_test_folder_id', '!=', $folderId);
                            })
                            ->orderBy('title')
                            ->pluck('title', 'id');
                    })
                    ->required()
                    ->helperText('You can choose multiple mock tests to move them all in 1 click.'),
            ])
            ->action(function (array $data, array $arguments) {
                if (empty($arguments['folder'])) {
                    throw new \Exception('No folder specified.');
                }
                $folder = $this->findMockTestFolder((int) $arguments['folder']);
                $testIds = (array) ($data['test_ids'] ?? []);
                if (! empty($testIds)) {
                    $this->outline()->addMultipleTestsToFolder($folder, $testIds);
                    Notification::make()->title('Moved ' . count($testIds) . " mock tests into “{$folder->title}”")->success()->send();
                }
            });
    }

    // ------------------------------------------------------------------
    // Inline actions (wire:click in the Blade view)
    // ------------------------------------------------------------------

    public function addSubject(): void
    {
        $title = trim($this->newSubject);
        if ($title === '') {
            return;
        }
        $subject = $this->outline()->addSubject($this->getRecord(), $title);
        $this->newSubject = '';
        $this->dispatch('builder-focus', target: 'subject-'.$subject->id);
    }

    /** Adds a chapter and scrolls to it, so the admin can add its first content straight away. */
    public function addChapter(int $subjectId): void
    {
        $title = trim($this->newChapter[$subjectId] ?? '');
        if ($title === '') {
            return;
        }
        $chapter = $this->outline()->addChapter($this->findSubject($subjectId), $title);
        $this->newChapter[$subjectId] = '';
        $this->dispatch('builder-focus', target: 'chapter-'.$chapter->id, openMenu: true);
    }

    public function deleteContent(int $id): void
    {
        $this->outline()->deleteContent($this->findContent($id));
    }

    public function deleteChapter(int $id): void
    {
        $this->outline()->deleteChapter($this->findChapter($id));
    }

    /** Subjects are deleted with their chapters and contents; mock tests are only taken off the course page. */
    public function removeEntry(int $entryId): void
    {
        $this->outline()->removeEntry(CurriculumItem::where('course_id', $this->getRecord()->id)->findOrFail($entryId));
    }

    // ---- drag and drop ----

    public function reorderEntries(array $ids): void
    {
        $this->outline()->reorderEntries($this->getRecord(), array_map(fn ($id) => (int) str_replace('entry-', '', $id), $ids));
    }

    public function arrangeChapters(int $subjectId, array $ids): void
    {
        $this->outline()->arrangeChapters($this->findSubject($subjectId), array_map(fn ($id) => (int) str_replace('chapter-', '', $id), $ids));
    }

    public function arrangeContents(int $chapterId, array $ids): void
    {
        $this->outline()->arrangeContents($this->findChapter($chapterId), array_map(fn ($id) => (int) str_replace('content-', '', $id), $ids));
    }

    public function deleteMockTestFolder(int $id): void
    {
        $this->outline()->deleteMockTestFolder($this->findMockTestFolder($id));
        Notification::make()->title('Mock test folder deleted')->success()->send();
    }

    public function removeTestFromFolder(int $testId): void
    {
        $test = Test::where('course_id', $this->getRecord()->id)->findOrFail($testId);
        $this->outline()->removeTestFromFolder($test);
        Notification::make()->title('Mock test moved back to standalone course list')->success()->send();
    }

    public function arrangeFolderTests(int $folderId, array $ids): void
    {
        if ($folderId === 0) {
            foreach ($ids as $id) {
                $testId = (int) str_replace('test-', '', $id);
                $test = Test::where('course_id', $this->getRecord()->id)->find($testId);
                if ($test && $test->mock_test_folder_id !== null) {
                    $this->outline()->removeTestFromFolder($test);
                }
            }
            return;
        }

        $folder = $this->findMockTestFolder($folderId);
        $this->outline()->reorderFolderTests($folder, array_map(fn ($id) => (int) str_replace('test-', '', $id), $ids));
    }

    public function moveTestToFolder(int $testId, int $folderId): void
    {
        $test = Test::where('course_id', $this->getRecord()->id)->findOrFail($testId);
        if ($folderId > 0) {
            $folder = $this->findMockTestFolder($folderId);
            $this->outline()->addTestToFolder($folder, $test);
            Notification::make()->title("Moved “{$test->title}” into folder “{$folder->title}”")->success()->send();
        } else {
            $this->outline()->removeTestFromFolder($test);
            Notification::make()->title("Moved “{$test->title}” to standalone list")->success()->send();
        }
    }

    private function findMockTestFolder(int $id): MockTestFolder
    {
        return MockTestFolder::where('course_id', $this->getRecord()->id)->findOrFail($id);
    }

    // ------------------------------------------------------------------

    private function outline(): CourseOutline
    {
        return app(CourseOutline::class);
    }

    // Lookups are always scoped to this course, so ids from the browser can't touch other courses.

    private function findSubject(int $id): Subject
    {
        return $this->getRecord()->subjects()->findOrFail($id);
    }

    private function findChapter(int $id): Chapter
    {
        return Chapter::whereIn('subject_id', $this->getRecord()->subjects()->pluck('id'))->findOrFail($id);
    }

    private function findContent(int $id): ChapterContent
    {
        return ChapterContent::whereIn('chapter_id', Chapter::whereIn('subject_id', $this->getRecord()->subjects()->pluck('id'))->pluck('id'))->findOrFail($id);
    }
}
