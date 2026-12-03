<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Event;
use App\Models\EventRegistration;

class EventParticipantExportService
{
    /**
     * One row per confirmed registration — name/first name always present
     * for a member; nationality and date of birth come from their profile
     * and are blank when not on file. A companion registered by hand (no
     * user account) only has the one name string typed in at registration,
     * so their row carries just that, with the rest left blank rather than
     * guessed at.
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public function build(Event $event): array
    {
        $event->loadMissing('registrations.user.detail');

        $rows = $event->confirmedRegistrations
            ->sortBy(fn (EventRegistration $reg) => $reg->isNonMember() ? $reg->non_member_name : $reg->user?->detail?->last_name)
            ->map(fn (EventRegistration $reg) => $reg->isNonMember()
                ? [(string) $reg->non_member_name, '', '', '']
                : [
                    $reg->user?->detail?->last_name ?? '',
                    $reg->user?->detail?->first_name ?? '',
                    $reg->user?->detail?->nationality ?? '',
                    $reg->user?->detail?->date_of_birth?->format('d/m/Y') ?? '',
                ])
            ->values()
            ->all();

        return [
            'headers' => [__('Name'), __('First name'), __('Nationality'), __('Date of birth')],
            'rows' => $rows,
        ];
    }
}
