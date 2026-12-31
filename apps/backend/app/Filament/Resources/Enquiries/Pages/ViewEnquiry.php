<?php

namespace App\Filament\Resources\Enquiries\Pages;

use App\Filament\Crm\EnquiryConversionAction;
use App\Filament\Resources\Enquiries\EnquiryResource;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Enquiries\Models\EnquiryNote;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewEnquiry extends ViewRecord
{
    protected static string $resource = EnquiryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EnquiryConversionAction::make(),
            EnquiryConversionAction::viewConverted(),
            EnquiryResource::statusAction(),
            EnquiryResource::assignAction(),
            EnquiryResource::eraseAction(),
        ];
    }

    /** Audit history of this enquiry (status and assignment changes, notes, notifications). */
    public function infolist(Schema $schema): Schema
    {
        return parent::infolist($schema)->components([
            ...static::getResource()::infolist(Schema::make($this))->getComponents(),
            Section::make('History')->columnSpanFull()->collapsible()->schema([
                RepeatableEntry::make('history')->hiddenLabel()
                    ->state(fn (Enquiry $record) => AuditLog::query()
                        ->where(fn ($q) => $q->where(['auditable_type' => $record->getMorphClass(), 'auditable_id' => $record->id]))
                        ->orWhere(fn ($q) => $q->where('auditable_type', (new EnquiryNote)->getMorphClass())
                            ->whereIn('auditable_id', $record->notes()->pluck('id')))
                        ->with('user')->latest('created_at')->latest('id')->limit(50)->get()
                        ->map(fn (AuditLog $l) => [
                            'when' => $l->created_at->format('j M Y, H:i'),
                            'who' => $l->user->name ?? 'Website / system',
                            'what' => self::describe($l),
                        ])->all())
                    ->schema([
                        TextEntry::make('when')->hiddenLabel(),
                        TextEntry::make('who')->hiddenLabel(),
                        TextEntry::make('what')->hiddenLabel(),
                    ])->columns(3)->contained(false),
            ]),
        ]);
    }

    private static function describe(AuditLog $l): string
    {
        $new = $l->new_values ?? [];

        return match (true) {
            $l->event === 'enquiry.created' => 'Enquiry received',
            $l->event === 'enquiry_note.created' => 'Note added',
            $l->event === 'enquiry.updated' && array_key_exists('status', $new) => 'Status changed to '.str_replace('_', ' ', (string) $new['status']),
            $l->event === 'enquiry.updated' && array_key_exists('assigned_to', $new) => $new['assigned_to'] ? 'Assigned' : 'Unassigned',
            default => $l->description ?? $l->event,
        };
    }
}
