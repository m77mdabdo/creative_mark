<?php

namespace App\Filament\Resources\ConsultationRequests\Tables;

use App\Consultation\MailStrings;
use App\Enums\ConsultationStatus;
use App\Models\LeadAttribution;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ConsultationRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['assignee', 'attribution']))
            ->defaultSort('created_at', 'desc')
            ->poll('60s')
            ->columns([
                TextColumn::make('reference')->label(__('Reference'))->searchable()->fontFamily('mono')->copyable(),
                TextColumn::make('name')->label(__('Client'))->searchable()->description(fn ($record) => $record->email),
                TextColumn::make('preferred_date')->label(__('Preferred time'))->date()->sortable()
                    ->description(fn ($record) => $record->preferred_slot.' · '.__('Riyadh time')),
                TextColumn::make('meeting_mode')->label(__('Meeting'))->badge()->color('gray')->formatStateUsing(fn ($state) => MailStrings::get(app()->getLocale(), "mode_{$state}")),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn ($state) => $state->label())->color(fn ($state) => $state->color()),
                TextColumn::make('assignee.name')->label(__('Assigned to'))->placeholder('—'),
                TextColumn::make('attribution.utm_source')->label(__('Source'))->badge()->color('warning')->placeholder(__('Direct'))
                    ->description(fn ($record) => $record->attribution?->utm_campaign)->toggleable(),
                IconColumn::make('notified_at')->label(__('Emailed'))->boolean()->getStateUsing(fn ($record) => $record->notified_at !== null && $record->mail_error === null),
                TextColumn::make('created_at')->label(__('Received'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))
                    ->options(collect(ConsultationStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])),
                SelectFilter::make('source')->label(__('Source'))
                    ->options(fn () => LeadAttribution::query()->whereNotNull('utm_source')->distinct()->orderBy('utm_source')->limit(100)->pluck('utm_source', 'utm_source')->all())
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null) ? $query->whereHas('attribution', fn ($q) => $q->where('utm_source', $data['value'])) : $query),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }
}
