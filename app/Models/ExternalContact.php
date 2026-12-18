<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An external (non-member) correspondent whose mail was forwarded onward by
 * PollInboundMail::forwardViaRule() — each gets a reusable proxy address
 * (`sas+{local}-at-{domain}@...`) so a reply routes back through our own
 * domain instead of landing straight in their real inbox. See the
 * external-contact-reply-routing plan for the full design.
 *
 * @property int $id
 * @property string $email
 * @property string $proxy_address
 * @property string|null $name
 * @property string|null $company
 * @property string|null $phone
 * @property string|null $purpose
 * @property string|null $notes
 * @property string|null $category
 * @property int|null $created_by
 * @property Carbon|null $last_forwarded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ExternalContact extends Model
{
    protected $fillable = ['email', 'proxy_address', 'name', 'company', 'phone', 'purpose', 'notes', 'category', 'created_by', 'last_forwarded_at'];

    protected function casts(): array
    {
        return ['last_forwarded_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The single creation path for a contact — called both from the
     * automatic first-forward in PollInboundMail and from the admin "Add
     * contact" form, so there's exactly one place that mints a proxy
     * address.
     */
    public static function findOrCreateFor(string $email, ?string $displayName = null): self
    {
        $email = strtolower(trim($email));

        $existing = static::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing) {
            return $existing;
        }

        return static::create([
            'email' => $email,
            'proxy_address' => self::generateProxyAddress($email),
            'name' => $displayName,
        ]);
    }

    public static function resolveByProxyAddress(string $address): ?self
    {
        return static::whereRaw('LOWER(proxy_address) = ?', [strtolower(trim($address))])->first();
    }

    /**
     * Human-readable format matching the old (pre-this-app) system:
     * `sas+<local>-at-<domain>@<our domain>` — familiar to bureau members,
     * not an opaque token. Collisions (two different real addresses
     * sanitizing to the same local-part) get a numeric suffix, same
     * pattern as PollInboundMail::storeMedicalCertificate()'s filename
     * de-duplication.
     */
    private static function generateProxyAddress(string $email): string
    {
        $base = ThemeSetting::get('mail_inbound_address', config('club.mail_address', 'club@example.com'));
        $domain = explode('@', $base, 2)[1] ?? 'example.com';

        $encoded = preg_replace('/[^a-z0-9.+_-]/', '-', str_replace('@', '-at-', $email)) ?? '';
        $proxy = "sas+{$encoded}@{$domain}";

        for ($i = 2; static::where('proxy_address', $proxy)->exists(); $i++) {
            $proxy = "sas+{$encoded}-{$i}@{$domain}";
        }

        return $proxy;
    }
}
