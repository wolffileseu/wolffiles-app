<?php

namespace App\Filament\Resources;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Actions\ViewAction;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use App\Filament\Resources\PmConversationResource\Pages\ListPmConversations;
use App\Filament\Resources\PmConversationResource\Pages\ViewPmConversation;
use App\Filament\Resources\PmConversationResource\Pages;
use App\Models\Pm\PmAdminAccessLog;
use App\Models\Pm\PmConversation;
use App\Models\Pm\PmEvidenceSnapshot;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PmConversationResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = PmConversation::class;

    protected static string | \BackedEnum | null $navigationIcon = "heroicon-o-chat-bubble-left-right";

    protected static string | \UnitEnum | null $navigationGroup = "PM System";

    protected static ?string $navigationLabel = "Conversations";

    protected static ?string $modelLabel = "PM Conversation";

    protected static ?string $pluralModelLabel = "PM Conversations";

    protected static ?int $navigationSort = 2;


    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make("id")
                    ->label(__("ID"))
                    ->sortable()
                    ->size("sm"),

                TextColumn::make("type")
                    ->label(__("Type"))
                    ->badge()
                    ->color(fn (string $state): string => $state === "group" ? "info" : "gray")
                    ->size("sm"),

                TextColumn::make("subject")
                    ->label(__("Subject"))
                    ->limit(40)
                    ->placeholder(__("(no subject)"))
                    ->size("sm"),

                TextColumn::make("participants_summary")
                    ->label(__("Participants"))
                    ->getStateUsing(function ($record) {
                        return $record->participants
                            ->take(4)
                            ->map(fn ($p) => $p->user?->name ?? "(deleted)")
                            ->implode(", ");
                    })
                    ->wrap()
                    ->size("sm"),

                TextColumn::make("message_count")
                    ->label(__("Msgs"))
                    ->numeric()
                    ->sortable()
                    ->alignCenter()
                    ->size("sm"),

                IconColumn::make("locked")
                    ->label(__("Locked"))
                    ->boolean()
                    ->size("sm"),

                TextColumn::make("last_message_at")
                    ->label(__("Last activity"))
                    ->dateTime("Y-m-d H:i")
                    ->sortable()
                    ->placeholder(__("never"))
                    ->size("sm"),

                TextColumn::make("created_at")
                    ->label(__("Created"))
                    ->date("Y-m-d")
                    ->sortable()
                    ->size("sm")
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make("type")
                    ->options([
                        "direct" => "Direct (1:1)",
                        "group"  => "Group",
                    ]),

                TernaryFilter::make("locked")
                    ->label(__("Lock state"))
                    ->trueLabel(__("Locked only"))
                    ->falseLabel(__("Unlocked only")),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label(__("View")),
            ])
            ->toolbarActions([])
            ->defaultSort("last_message_at", "desc");
    }

    public static function infolist(Schema $schema): Schema
    {
        $schema->getRecord()?->loadMissing(["messages.sender", "messages.attachments", "participants.user"]);

        return $schema->components([
            Section::make("Conversation #" . $schema->getRecord()?->id)
                ->schema([
                    TextEntry::make("type")->badge()->color(fn ($state) => $state === "group" ? "info" : "gray"),
                    TextEntry::make("subject")->placeholder(__("(no subject)")),
                    TextEntry::make("creator.name")->label(__("Created by")),
                    TextEntry::make("created_at")->dateTime(),
                    TextEntry::make("last_message_at")->dateTime()->placeholder(__("never")),
                    IconEntry::make("locked")->boolean(),
                    TextEntry::make("message_count")->numeric(),
                ])
                ->columns(3),

            Section::make(__("Participants"))
                ->schema([
                    RepeatableEntry::make("participants")
                        ->schema([
                            TextEntry::make("user.name")->label(__("User"))->weight("bold"),
                            TextEntry::make("joined_at")->dateTime("Y-m-d H:i"),
                            TextEntry::make("left_at")->dateTime("Y-m-d H:i")->placeholder(__("active")),
                            TextEntry::make("last_read_at")->dateTime("Y-m-d H:i")->placeholder(__("never")),
                        ])
                        ->columns(4),
                ])
                ->collapsed(),

            Section::make(__("Messages"))
                ->schema([
                    RepeatableEntry::make("messages")
                        ->schema([
                            TextEntry::make("sender.name")
                                ->label(__("From"))
                                ->weight("bold")
                                ->columnSpan(1),
                            TextEntry::make("created_at")
                                ->label(__("Sent"))
                                ->dateTime("Y-m-d H:i:s")
                                ->columnSpan(1),
                            TextEntry::make("ip_address")
                                ->label(__("IP"))
                                ->copyable()
                                ->columnSpan(1),
                            TextEntry::make("body")
                                ->label(__("Body"))
                                ->placeholder(fn ($record) => $record?->body_purged_at ? "(purged by retention on " . $record->body_purged_at->format("Y-m-d") . ")" : "(empty)")
                                ->columnSpanFull()
                                ->html(),
                            TextEntry::make("files")
                                ->label(__("messages.dm_files"))
                                ->state(fn ($record) => view("filament.infolists.pm-attachments", ["attachments" => $record->attachments, "canDownload" => true]))
                                ->visible(fn ($record) => (bool) $record?->attachments->isNotEmpty())
                                ->columnSpanFull(),
                        ])
                        ->columns(3),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            "index" => ListPmConversations::route("/"),
            "view"  => ViewPmConversation::route("/{record}"),
        ];
    }
}
