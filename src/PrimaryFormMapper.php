<?php

/**
 * Turns an OpenEMR facility or provider into a new Configure Primary form, and finds the primary
 * an NPI or id already has. Pure: the rows come from PrimarySources.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn;

use OpenEMR\Modules\Dorn\models\CustomerPrimaryInfoView;

final class PrimaryFormMapper
{
    /** @param array<string, mixed> $facility a `facility` row */
    public static function fromFacility(array $facility): CustomerPrimaryInfoView
    {
        $primary = new CustomerPrimaryInfoView();
        $primary->primaryId = null;
        $primary->npi = self::text($facility, 'facility_npi');
        $primary->primaryName = self::text($facility, 'name');
        $primary->primaryPhone = self::text($facility, 'phone');
        $primary->primaryEmail = self::text($facility, 'email');
        $primary->primaryAddress1 = self::text($facility, 'street');
        $primary->primaryAddress2 = '';
        $primary->primaryCity = self::text($facility, 'city');
        $primary->primaryState = strtoupper(self::text($facility, 'state'));
        $primary->primaryZipCode = self::zip(self::text($facility, 'postal_code'));
        return $primary;
    }

    /**
     * A provider with their own lab account. NPI and name come from the user. The address comes from
     * the user when the user has a street address, otherwise from their default facility. The phone
     * (work, then main) and the email come from the user when set, otherwise from the facility.
     *
     * @param array<string, mixed>      $user     a `users` row
     * @param array<string, mixed>|null $facility the user's `facility_id` row, when there is one
     */
    public static function fromProvider(array $user, ?array $facility): CustomerPrimaryInfoView
    {
        $facility = $facility ?? [];
        $primary = new CustomerPrimaryInfoView();
        $primary->primaryId = null;
        $primary->npi = self::text($user, 'npi');
        $primary->primaryName = self::providerName($user);
        if (self::text($user, 'street') !== '') {
            $primary->primaryAddress1 = self::text($user, 'street');
            $primary->primaryAddress2 = self::text($user, 'streetb');
            $primary->primaryCity = self::text($user, 'city');
            $primary->primaryState = strtoupper(self::text($user, 'state'));
            $primary->primaryZipCode = self::zip(self::text($user, 'zip'));
        } else {
            $primary->primaryAddress1 = self::text($facility, 'street');
            $primary->primaryAddress2 = '';
            $primary->primaryCity = self::text($facility, 'city');
            $primary->primaryState = strtoupper(self::text($facility, 'state'));
            $primary->primaryZipCode = self::zip(self::text($facility, 'postal_code'));
        }
        $primary->primaryPhone = self::firstSet([self::text($user, 'phonew1'), self::text($user, 'phone'), self::text($facility, 'phone')]);
        $primary->primaryEmail = self::firstSet([self::text($user, 'email'), self::text($facility, 'email')]);
        return $primary;
    }

    /**
     * "First Middle Last Suffix", leaving out blank parts.
     *
     * @param array<string, mixed> $user
     */
    public static function providerName(array $user): string
    {
        $parts = array_filter(
            [self::text($user, 'fname'), self::text($user, 'mname'), self::text($user, 'lname'), self::text($user, 'suffix')],
            fn(string $part) => $part !== ''
        );
        return implode(' ', $parts);
    }

    /**
     * Facilities marked inactive aren't offered. The column exists from OpenEMR 7.0.2, so a row
     * without it counts as active.
     *
     * @param array<string, mixed> $facility
     */
    public static function isActiveFacility(array $facility): bool
    {
        return (int) ($facility['inactive'] ?? 0) === 0;
    }

    /**
     * The primary that already has this NPI (ignoring spaces around it); null when none does.
     *
     * @param iterable<CustomerPrimaryInfoView> $primaries
     */
    public static function findByNpi(iterable $primaries, string $npi): ?CustomerPrimaryInfoView
    {
        $npi = trim($npi);
        if ($npi === '') {
            return null;
        }
        foreach ($primaries as $primary) {
            if (trim((string) $primary->npi) === $npi) {
                return $primary;
            }
        }
        return null;
    }

    /**
     * The primary with this id (a GUID, compared ignoring case); null when none has it.
     *
     * @param iterable<CustomerPrimaryInfoView> $primaries
     */
    public static function findById(iterable $primaries, string $primaryId): ?CustomerPrimaryInfoView
    {
        $primaryId = trim($primaryId);
        if ($primaryId === '') {
            return null;
        }
        foreach ($primaries as $primary) {
            if (strcasecmp((string) $primary->primaryId, $primaryId) === 0) {
                return $primary;
            }
        }
        return null;
    }

    /** Nine digits become ZIP+4 ("741031234" to "74103-1234"); anything else is only trimmed. */
    public static function zip(string $zip): string
    {
        $zip = trim($zip);
        return preg_match('/^\d{9}$/', $zip) === 1 ? substr($zip, 0, 5) . '-' . substr($zip, 5) : $zip;
    }

    /** @param array<string, mixed> $row */
    private static function text(array $row, string $key): string
    {
        return trim((string) ($row[$key] ?? ''));
    }

    /** @param array<int, string> $values */
    private static function firstSet(array $values): string
    {
        foreach ($values as $value) {
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }
}
