<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * An invite email must be able to reach a real person (TI2-174): its domain must have a mail server,
 * and it must not be a throwaway email service. Run it after the "email" format rule.
 *
 * Resolve it with app(RealEmail::class) so tests can swap the DNS lookup for a fake.
 */
class RealEmail implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! str_contains($value, '@')) {
            return;
        }
        $domain = strtolower(trim(substr($value, strrpos($value, '@') + 1), " \t\n\r\0\x0B."));

        foreach ((array) config('hams.disposable_email_domains', []) as $throwaway) {
            if ($domain === $throwaway || str_ends_with($domain, '.'.$throwaway)) {
                $fail(trans('hams.email_disposable', ['domain' => $domain]));

                return;
            }
        }

        if (config('hams.check_email_domains') && ! $this->receivesMail($domain)) {
            $fail(trans('hams.email_no_mail_server', ['domain' => $domain]));
        }
    }

    /**
     * A domain receives mail when it has an MX record that is not the "no mail" record (RFC 7505),
     * or, without MX records, an address record (RFC 5321).
     */
    protected function receivesMail(string $domain): bool
    {
        $mx = @dns_get_record($domain.'.', DNS_MX) ?: [];
        if ($mx !== []) {
            return collect($mx)->contains(fn (array $record) => ! in_array($record['target'] ?? '', ['', '.'], true));
        }

        return (bool) (@dns_get_record($domain.'.', DNS_A) ?: @dns_get_record($domain.'.', DNS_AAAA));
    }
}
