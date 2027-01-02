<?php

namespace App\Filament\Pages;

use App\Http\Middleware\SetAdminLocale;
use App\Models\HandbookRevision;
use App\Support\Handbook as Book;
use Filament\Actions\Action;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** Handbuch für alle, die Dateien prüfen: lesen, durchsuchen, drucken und hier auch bearbeiten. */
class Handbook extends Page
{
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $slug = 'handbook';
    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.pages.handbook';

    #[Url(except: '')]
    public string $chapter = '';

    #[Url(as: 'lang', except: '')]
    public string $locale = '';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** '', 'chapter' oder 'all' */
    #[Url(except: '')]
    public string $print = '';

    public bool $editing = false;
    public bool $showHistory = false;
    public ?string $previewHtml = null;

    /** Stand, der beim Öffnen des Editors galt */
    #[Locked]
    public ?int $seen = null;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return Book::canEdit(auth()->user());
    }

    public static function getNavigationLabel(): string
    {
        return __('handbook.title');
    }

    public function getTitle(): string
    {
        return __('handbook.title');
    }

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::ScreenTwoExtraLarge;
    }

    public static function url(string $chapter = '', ?string $locale = null, array $more = []): string
    {
        return static::getUrl(array_filter(['chapter' => $chapter, 'lang' => $locale]) + $more);
    }

    /** Knopf „Hilfe“ für andere Seiten, öffnet das passende Kapitel. */
    public static function helpAction(string $chapter): Action
    {
        return Action::make('handbook')
            ->label(__('Help'))
            ->icon('heroicon-o-question-mark-circle')
            ->color('gray')
            ->url(fn () => static::url($chapter))
            ->openUrlInNewTab()
            ->visible(fn () => static::canAccess());
    }

    public function mount(): void
    {
        $this->normalize();
    }

    /** Werte aus der Adresse oder dem Browser auf Bekanntes begrenzen. */
    private function normalize(): void
    {
        if (! isset(Book::chapters()[$this->chapter])) {
            $this->chapter = (string) array_key_first(Book::chapters());
        }
        if (! isset(Book::LOCALES[$this->locale])) {
            $this->locale = Book::localeFor(auth()->user(), request()->cookie(SetAdminLocale::COOKIE));
        }
        if (! in_array($this->print, ['', 'chapter', 'all'], true)) {
            $this->print = '';
        }
        $this->search = mb_substr($this->search, 0, 100);
    }

    public function updated(string $property): void
    {
        $this->normalize();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            MarkdownEditor::make('body')
                ->label(__('handbook.text'))
                ->helperText(__('handbook.text_help'))
                ->toolbarButtons([['bold', 'italic', 'link'], ['heading'], ['bulletList', 'orderedList', 'table', 'codeBlock'], ['undo', 'redo']])
                ->required()
                ->maxLength(Book::MAX_LENGTH),
        ]);
    }

    private function guard(): void
    {
        abort_unless(Book::canEdit(auth()->user()), 403);
        $this->normalize();
    }

    public function edit(): void
    {
        $this->guard();
        $this->seen = Book::latest($this->chapter, $this->locale)?->id;
        $this->form->fill(['body' => Book::text($this->chapter, $this->locale)]);
        [$this->editing, $this->showHistory, $this->previewHtml] = [true, false, null];
    }

    public function cancel(): void
    {
        [$this->editing, $this->previewHtml, $this->data] = [false, null, []];
    }

    public function preview(): void
    {
        $this->guard();
        $this->previewHtml = Book::render((string) $this->form->getState()['body'], $this->locale)->html;
    }

    public function save(): void
    {
        $this->guard();
        $result = Book::save($this->chapter, $this->locale, (string) $this->form->getState()['body'], auth()->id(), $this->seen);
        if ($result === 'conflict') {
            $name = Book::latest($this->chapter, $this->locale)?->user?->name ?? __('handbook.somebody');
            Notification::make()->title(__('handbook.conflict', ['name' => $name]))->danger()->persistent()->send();

            return;
        }
        $this->cancel();
        $this->tell($result, 'saved');
    }

    public function restoreRevision(int $id): void
    {
        $this->guard();
        $this->tell(Book::restore($this->revision($id), auth()->id()), 'restored');
    }

    public function resetChapter(): void
    {
        $this->guard();
        $this->tell(Book::reset($this->chapter, $this->locale, auth()->id()), 'kind_reset');
    }

    public function acceptOriginal(): void
    {
        $this->guard();
        Book::acceptOriginal($this->chapter, $this->locale);
    }

    private function tell(string $result, string $done): void
    {
        $ok = $result === 'saved';
        Notification::make()->title(__('handbook.'.($ok ? $done : 'unchanged')))->status($ok ? 'success' : 'info')->send();
    }

    /** Nur Stände des offenen Kapitels; die Nummer kommt aus dem Browser. */
    private function revision(int $id): HandbookRevision
    {
        return HandbookRevision::where(['chapter' => $this->chapter, 'locale' => $this->locale])->findOrFail($id);
    }

    protected function getViewData(): array
    {
        $texts = Book::texts($this->locale);
        $titles = collect($texts)->map(fn ($text, $chapter) => Book::title($text, $chapter))->all();
        $slugs = array_keys($texts);
        $at = (int) array_search($this->chapter, $slugs, true);
        $latest = Book::latest($this->chapter, $this->locale);

        return [
            'titles' => $titles,
            'text' => Book::render($texts[$this->chapter] ?? '', $this->locale),
            'all' => $this->print === 'all' ? collect($texts)->map(fn ($text) => Book::render($text, $this->locale)->html)->all() : [],
            'previous' => $slugs[$at - 1] ?? null,
            'next' => $slugs[$at + 1] ?? null,
            'latest' => $latest,
            'outdated' => Book::outdated($latest),
            'original' => Book::outdated($latest) ? Book::original($this->chapter, $this->locale) : null,
            'results' => trim($this->search) !== '' ? Book::search($this->search, $this->locale) : null,
            'revisions' => $this->showHistory
                ? HandbookRevision::with('user:id,name')->where(['chapter' => $this->chapter, 'locale' => $this->locale])->latest('id')->limit(100)->get()
                : null,
        ];
    }
}
