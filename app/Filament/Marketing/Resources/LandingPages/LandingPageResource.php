<?php

namespace App\Filament\Marketing\Resources\LandingPages;

use App\Filament\Marketing\Resources\LandingPages\Pages\CreateLandingPage;
use App\Filament\Marketing\Resources\LandingPages\Pages\EditLandingPage;
use App\Filament\Marketing\Resources\LandingPages\Pages\ListLandingPages;
use App\Filament\Support\IconPicker;
use App\Filament\Support\SectionForm;
use App\Models\LandingPage;
use App\Models\Service;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder as Query;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

/**
 * Campaign landing pages. One language per page; content is a list of blocks the media buyer adds, orders and
 * fills in. The lead form sits beside the hero (below it on phones) and every call-to-action scrolls to it.
 */
class LandingPageResource extends Resource
{
    protected static ?string $model = LandingPage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRocketLaunch;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationGroup(): ?string
    {
        return __('Campaigns');
    }

    public static function getModelLabel(): string
    {
        return __('Landing page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Landing pages');
    }

    /** Views, leads and conversion rate of the last 30 days, summed in SQL (no query per row). */
    public static function getEloquentQuery(): Query
    {
        $since = now(config('consultation.timezone'))->subDays(29)->toDateString();

        return parent::getEloquentQuery()
            ->withSum(['stats as views_30' => fn ($q) => $q->where('date', '>=', $since)], 'views')
            ->withSum(['stats as leads_30' => fn ($q) => $q->where('date', '>=', $since)], 'leads');
    }

    private static function text(string $name, string $label, int $max, bool $required = false): TextInput
    {
        return TextInput::make($name)->label($label)->maxLength($max)->required($required);
    }

    private static function area(string $name, string $label, int $max, int $rows = 3): Textarea
    {
        return Textarea::make($name)->label($label)->maxLength($max)->rows($rows)->autosize();
    }

    /** @return list<Block> */
    public static function blocks(): array
    {
        return [
            Block::make('hero')->label(__('Hero (top of the page)'))->icon('heroicon-o-sparkles')->maxItems(1)->schema([
                self::text('eyebrow', __('Small line above the headline'), 80),
                self::text('headline', __('Headline'), 160, true),
                self::area('subheadline', __('Sub-headline'), 400),
                SectionForm::mediaSelect('media', __('Background image')),
                Repeater::make('points')->label(__('Short points under the headline'))->maxItems(4)->defaultItems(0)
                    ->simple(self::text('text', __('Point'), 120, true))->reorderableWithButtons(),
            ]),
            Block::make('benefits')->label(__('Benefits'))->icon('heroicon-o-check-badge')->schema([
                self::text('title', __('Title'), 160),
                self::area('intro', __('Introduction'), 400, 2),
                Repeater::make('items')->label(__('Benefits'))->minItems(1)->maxItems(12)->reorderableWithButtons()->collapsible()
                    ->itemLabel(fn (array $state) => $state['title'] ?? null)->columns(2)->schema([
                        IconPicker::make('icon'),
                        self::text('title', __('Title'), 120, true),
                        self::area('text', __('Text'), 400, 2)->columnSpanFull(),
                    ]),
            ]),
            Block::make('steps')->label(__('Steps'))->icon('heroicon-o-list-bullet')->schema([
                self::text('title', __('Title'), 160),
                Repeater::make('items')->label(__('Steps'))->minItems(1)->maxItems(8)->reorderableWithButtons()->collapsible()
                    ->itemLabel(fn (array $state) => $state['title'] ?? null)->schema([
                        self::text('title', __('Title'), 120, true),
                        self::area('text', __('Text'), 400, 2),
                    ]),
            ]),
            Block::make('imageText')->label(__('Image and text'))->icon('heroicon-o-photo')->columns(2)->schema([
                self::text('title', __('Title'), 160)->columnSpanFull(),
                self::area('text', __('Text'), 1500, 5)->columnSpanFull(),
                SectionForm::mediaSelect('media', __('Image')),
                Select::make('imageSide')->label(__('Image side'))->native(false)->default('start')
                    ->options(['start' => __('Before the text'), 'end' => __('After the text')]),
            ]),
            Block::make('figures')->label(__('Figures'))->icon('heroicon-o-chart-bar')->schema([
                self::text('title', __('Title'), 160),
                Repeater::make('items')->label(__('Figures'))->helperText(__('Only verified figures (RULE-01).'))->minItems(1)->maxItems(4)->columns(2)->schema([
                    self::text('value', __('Value'), 24, true),
                    self::text('label', __('Label'), 120, true),
                ]),
            ]),
            Block::make('faq')->label(__('Questions'))->icon('heroicon-o-question-mark-circle')->schema([
                self::text('title', __('Title'), 160),
                Repeater::make('items')->label(__('Questions'))->minItems(1)->maxItems(12)->reorderableWithButtons()->collapsible()
                    ->itemLabel(fn (array $state) => $state['question'] ?? null)->schema([
                        self::text('question', __('Question'), 200, true),
                        self::area('answer', __('Answer'), 1200, 3)->required(),
                    ]),
            ]),
            Block::make('cta')->label(__('Call to action'))->icon('heroicon-o-cursor-arrow-rays')->schema([
                self::text('title', __('Title'), 160, true),
                self::area('text', __('Text'), 400, 2),
                self::text('button', __('Button text'), 60),
            ]),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make(__('Page'))->columnSpan(['default' => 3, 'lg' => 2])->columns(2)->schema([
                TextInput::make('title')->label(__('Page title'))->required()->maxLength(160)
                    ->helperText(__('Shown in the browser tab and when the link is shared.'))
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set, ?string $state, string $operation) => $operation === 'create' && blank($get('slug')) ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->label(__('Address'))->required()->maxLength(80)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                    ->prefix(fn (Get $get) => '/'.($get('locale') ?: 'ar').'/lp/')->extraInputAttributes(['dir' => 'ltr'])
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('locale', $get('locale')))
                    ->helperText(__('Lowercase English letters, numbers and dashes.')),
                Select::make('locale')->label(__('Language'))->required()->native(false)->live()->default('ar')
                    ->options(collect(Locales::ALL)->map(fn ($l) => $l['native'])->all()),
                Select::make('service')->label(__('Service the leads are about'))->native(false)->placeholder(__('None'))
                    ->options(fn () => Service::query()->live()->orderBy('sort_order')->withLocale(app()->getLocale())->get()->mapWithKeys(fn (Service $s) => [$s->slug => $s->t('title', app()->getLocale())])->all()),
                Textarea::make('meta_description')->label(__('Description for link previews'))->maxLength(300)->rows(2)->columnSpanFull(),
            ]),
            Section::make(__('Publishing'))->columnSpan(['default' => 3, 'lg' => 1])->schema([
                Select::make('status')->label(__('Status'))->required()->native(false)->default('draft')
                    ->options(['draft' => __('Draft'), 'published' => __('Published')])
                    ->helperText(__('Drafts open only for you (preview). Published pages are live for ads.')),
                Toggle::make('show_whatsapp')->label(__('Show the WhatsApp button'))->default(true),
            ]),
            Section::make(__('Content'))->columnSpanFull()->schema([
                Builder::make('blocks')->hiddenLabel()->blocks(self::blocks())->required()->minItems(1)->maxItems(20)
                    ->blockNumbers(false)->reorderableWithButtons()->collapsible()->cloneable()
                    ->addActionLabel(__('Add a block'))
                    ->default([['type' => 'hero', 'data' => ['headline' => '', 'points' => []]]]),
            ]),
            Section::make(__('Lead form'))->columnSpanFull()->columns(2)->schema([
                TextInput::make('form.title')->label(__('Form title'))->maxLength(160)->placeholder(__('Request a free consultation')),
                TextInput::make('form.submit')->label(__('Button text'))->maxLength(60)->placeholder(__('Request a free consultation')),
                CheckboxList::make('form.fields')->label(__('Extra fields (name and phone are always asked)'))->columns(2)->live()
                    ->options(['email' => __('Email'), 'company' => __('Company'), 'country' => __('Country'), 'message' => __('Message')]),
                CheckboxList::make('form.required')->label(__('Required extra fields'))->columns(2)
                    ->options(fn (Get $get) => collect(['email' => __('Email'), 'company' => __('Company'), 'country' => __('Country'), 'message' => __('Message')])->only((array) $get('form.fields'))->all()),
                TextInput::make('form.thanks_title')->label(__('Thank-you title'))->maxLength(160),
                Textarea::make('form.thanks_body')->label(__('Thank-you text'))->maxLength(600)->rows(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $rate = fn (LandingPage $p) => ($p->views_30 ?? 0) > 0 ? round(100 * ($p->leads_30 ?? 0) / $p->views_30, 1).'%' : '—';

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('Page'))->searchable()->weight('bold')->description(fn (LandingPage $p) => $p->path()),
                TextColumn::make('locale')->label(__('Language'))->formatStateUsing(fn ($state) => Locales::ALL[$state]['native'] ?? $state)->badge()->color('gray'),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state) => $state === 'published' ? __('Published') : __('Draft'))
                    ->color(fn ($state) => $state === 'published' ? 'success' : 'gray'),
                TextColumn::make('views_30')->label(__('Views (30 days)'))->numeric()->default(0)->sortable(),
                TextColumn::make('leads_30')->label(__('Leads (30 days)'))->numeric()->default(0)->sortable(),
                TextColumn::make('rate')->label(__('Conversion rate'))->state($rate),
                TextColumn::make('updated_at')->label(__('Last edited'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(['draft' => __('Draft'), 'published' => __('Published')]),
                SelectFilter::make('locale')->label(__('Language'))->options(collect(Locales::ALL)->map(fn ($l) => $l['native'])->all()),
            ])
            ->recordActions([
                Action::make('open')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (LandingPage $p) => $p->path(), shouldOpenInNewTab: true),
                EditAction::make(),
                Action::make('duplicate')->label(__('Duplicate'))->icon('heroicon-o-square-2-stack')->color('gray')
                    ->visible(fn () => (bool) auth()->user()?->can('create', LandingPage::class))
                    ->requiresConfirmation()->modalDescription(__('A draft copy is made, for example to test another headline.'))
                    ->action(function (LandingPage $p, $livewire) {
                        $copy = $p->replicate(['published_at', 'views_30', 'leads_30']);
                        $copy->forceFill([
                            'title' => Str::limit($p->title, 150, '').' (2)',
                            'slug' => Str::limit($p->slug, 70, '').'-'.Str::lower(Str::random(4)),
                            'status' => 'draft', 'created_by' => auth()->id(),
                        ])->save();
                        $livewire->redirect(EditLandingPage::getUrl(['record' => $copy]));
                    }),
                DeleteAction::make()->modalDescription(__('Deleting a page also deletes its visit and lead counts in the reports. Its leads are kept. To take a page offline and keep its numbers, set it to draft.')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLandingPages::route('/'),
            'create' => CreateLandingPage::route('/create'),
            'edit' => EditLandingPage::route('/{record}/edit'),
        ];
    }
}
