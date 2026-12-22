<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Http\Response;

class CalendarFeedController extends Controller
{
    public function ical(): Response
    {
        $events = Event::where('status', '!=', 'cancelled')
            ->where('event_date', '>=', now()->subMonths(3))
            ->where('event_date', '<=', now()->addMonths(4))
            ->withCount('confirmedRegistrations')
            ->orderBy('event_date')
            ->get();

        $clubName = config('app.name', 'DivingClub');
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//DivingClub-Manager//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.$clubName,
        ];

        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:event-'.$event->id.'@'.parse_url(config('app.url'), PHP_URL_HOST);
            $lines[] = $this->formatDtLine('DTSTART', $event->event_date, $event->event_time);
            $lines[] = $this->formatDtLine('DTEND', $event->end_date ?? $event->event_date, $event->end_time ?? $event->event_time);
            $lines[] = 'SUMMARY:'.$this->escape($event->title);
            if ($event->location) {
                $lines[] = 'LOCATION:'.$this->escape($event->location);
            }
            $desc = $event->description ? strip_tags($event->description) : '';
            $attendance = $event->confirmed_registrations_count.($event->max_participants ? '/'.$event->max_participants : '').' registered';
            $desc = $attendance.($desc ? '\n'.$desc : '');
            $lines[] = 'DESCRIPTION:'.$this->escape($desc);
            $lines[] = 'URL:'.route('events.show', $event);
            $lines[] = 'DTSTAMP:'.$event->updated_at->format('Ymd\THis\Z');
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        $folded = array_map(fn (string $line) => $this->fold($line), $lines);

        return response(implode("\r\n", $folded), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="calendar.ics"',
        ]);
    }

    /**
     * event_date/event_time are stored as plain date/time-of-day with no
     * timezone of their own (see Event::startsAt()) — always entered and
     * displayed as club-local wall-clock. Google Calendar and other clients
     * are unreliable with floating (timezone-less) DTSTART/DTEND values, so
     * timed events are converted to an absolute UTC instant here rather than
     * emitted as floating local time. An event with no time is all-day and
     * has no instant to convert, so it's emitted as a bare DATE value instead.
     */
    private function formatDtLine(string $property, Carbon|string $date, ?string $time): string
    {
        $dateStr = $date instanceof Carbon ? $date->format('Y-m-d') : (string) $date;

        if (! $time) {
            return $property.';VALUE=DATE:'.Carbon::parse($dateStr)->format('Ymd');
        }

        $utc = Carbon::parse("{$dateStr} {$time}", config('club.timezone'))->utc();

        return $property.':'.$utc->format('Ymd\THis\Z');
    }

    private function escape(string $text): string
    {
        return str_replace(["\n", ',', ';'], ['\\n', '\\,', '\\;'], $text);
    }

    /**
     * RFC 5545 §3.1: content lines longer than 75 octets must be folded —
     * split with a CRLF followed by a single leading space on the
     * continuation. Google Calendar is stricter than most clients about
     * this and silently mishandles unfolded long lines (e.g. long
     * DESCRIPTION values). Folding never splits a UTF-8 multi-byte
     * character across the boundary.
     */
    private function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $folded = [];
        $pos = 0;
        $length = strlen($line);

        while ($pos < $length) {
            $limit = $folded === [] ? 75 : 74;
            $chunk = $this->utf8SafeChunk($line, $pos, $limit);
            $folded[] = $chunk;
            $pos += strlen($chunk);
        }

        return implode("\r\n ", $folded);
    }

    private function utf8SafeChunk(string $line, int $offset, int $maxBytes): string
    {
        $len = min($maxBytes, strlen($line) - $offset);

        while ($len > 0 && $offset + $len < strlen($line) && (ord($line[$offset + $len]) & 0xC0) === 0x80) {
            $len--;
        }

        return substr($line, $offset, $len);
    }
}
