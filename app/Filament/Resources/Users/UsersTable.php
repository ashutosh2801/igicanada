<?php

namespace App\Filament\Resources\Users;

use App\Models\User;
use App\Notifications\AccountApproved;
use App\Notifications\AccountCancelled;
use App\Support\AdminStorefront;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->striped()
            ->modifyQueryUsing(fn ($query) => $query->with(['resellerProfile', 'priceTier']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('account_type')
                    ->label('Channel')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => str($state)->title())
                    ->color(fn (string $state): string => $state === 'retail' ? 'warning' : 'info')
                    ->visible(fn (): bool => AdminStorefront::current() === 'all'),
                TextColumn::make('resellerProfile.company')
                    ->label('Company')
                    ->searchable()
                    ->visible(fn (): bool => AdminStorefront::showsWholesaleFields()),
                TextColumn::make('email')->searchable(),
                TextColumn::make('email_verified_at')->label('Email verified')->dateTime()->placeholder('Not verified'),
                TextColumn::make('approval_status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'danger',
                    })
                    ->visible(fn (): bool => AdminStorefront::showsWholesaleFields()),
                TextColumn::make('priceTier.name')
                    ->label('Price tier')
                    ->visible(fn (): bool => AdminStorefront::showsWholesaleFields()),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('account_type')->label('Channel')->options([
                    'wholesale' => 'Wholesale',
                    'retail' => 'Retail',
                ])->visible(fn (): bool => AdminStorefront::current() === 'all'),
                SelectFilter::make('approval_status')->options([
                    'pending' => 'Pending review',
                    'approved' => 'Approved',
                    'suspended' => 'Suspended',
                    'rejected' => 'Rejected',
                ])->visible(fn (): bool => AdminStorefront::showsWholesaleFields()),
            ])
            ->recordActions([
                Action::make('approve')
                    ->color('success')
                    ->requiresConfirmation()
                    ->disabled(fn (User $record) => ! $record->hasVerifiedEmail())
                    ->tooltip(fn (User $record) => $record->hasVerifiedEmail() ? null : 'The business must verify its email before approval.')
                    ->visible(fn (User $record) => $record->account_type === 'wholesale' && $record->approval_status !== 'approved')
                    ->action(function (User $record): void {
                        $record->update([
                            'approval_status' => 'approved',
                            'approved_at' => now(),
                        ]);

                        $record->notify(new AccountApproved($record));
                    }),
                Action::make('reject')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->label('Cancel')
                    ->modalHeading('Cancel wholesale application')
                    ->modalDescription(fn (User $record) => "This will cancel {$record->name}'s application and send a cancellation email to {$record->email}.")
                    ->visible(fn (User $record) => $record->account_type === 'wholesale' && $record->approval_status === 'pending')
                    ->action(function (User $record): void {
                        $record->update([
                            'approval_status' => 'rejected',
                            'approved_at' => null,
                        ]);

                        $record->notify(new AccountCancelled($record));
                    }),
                Action::make('suspend')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (User $record) => $record->approval_status === 'approved' && $record->account_type !== 'admin')
                    ->action(fn (User $record) => $record->update([
                        'approval_status' => 'suspended',
                        'approved_at' => null,
                    ])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteSelected')
                        ->label('Delete selected')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Delete selected customers?')
                        ->modalDescription('Their addresses and carts are deleted too. Customers who have placed orders are skipped so order history stays intact. This cannot be undone.')
                        ->modalSubmitActionLabel('Yes, delete')
                        ->action(function (Collection $records): void {
                            // Never delete admins, and keep anyone with orders (orders restrict deletion).
                            $deletable = $records
                                ->reject(fn (User $user): bool => $user->account_type === 'admin')
                                ->reject(fn (User $user): bool => $user->orders()->exists());
                            $skipped = $records->count() - $deletable->count();

                            $deletable->each(fn (User $user) => $user->delete());

                            Notification::make()
                                ->title("Deleted {$deletable->count()} customer(s)")
                                ->body($skipped > 0 ? "{$skipped} skipped because they have orders. Suspend them instead." : null)
                                ->color($skipped > 0 ? 'warning' : 'success')
                                ->icon($skipped > 0 ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }
}
