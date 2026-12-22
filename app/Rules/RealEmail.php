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

        if (! config('hams.check_email_domains')) {
            return;
        }
        $receivesMail = $this->receivesMail($domain);
        if ($receivesMail === null) {
            // The lookup itself failed (a DNS hiccup), which says nothing about the address.
            $fail(trans('hams.email_check_failed', ['domain' => $domain]));
        } elseif (! $receivesMail) {
            $fail(trans('hams.email_no_mail_server', ['domain' => $domain]));
        }
    }

    /**
     * A domain receives mail when it has an MX record that is not the "no mail" record (RFC 7505),
     * or, without MX records, an address record (RFC 5321). Null when the lookup could not be done:
     * dns_get_record() gives an empty list for a domain without records and false only when DNS fails.
     */
    protected function receivesMail(string $domain): ?bool
    {
        $mx = @dns_get_record($domain.'.', DNS_MX);
        if ($mx === false) {
            return null;
        }
        if ($mx !== []) {
            return collect($mx)->contains(fn (array $record) => ! in_array($record['target'] ?? '', ['', '.'], true));
        }

        foreach ([DNS_A, DNS_AAAA] as $type) {
            $records = @dns_get_record($domain.'.', $type);
            if ($records === false) {
                return null;
            }
            if ($records !== []) {
                return true;
            }
        }

        return false;
    }
}
