<?php

/**
 * What the Labs API says is waiting for this practice (GET api/Customer/v1/ReadyItems): results with no ack or nack yet,
 * orders whose DORN status changed in the last 24 hours, and labs with a compendium newer than the last install. No PHI.
 *
 * Anything but a clean 200 is "unavailable" (an older Labs API without the endpoint answers 404): pages then show no badges
 * and the background service imports nothing from it.
 *
 * Pure, so it is unit-tested.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2026 Brad Sharp <brad.sharp@claimrev.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Webhook;

final class ReadyItems
{
    /**
     * @param list<array{resultGuid: string, labGuid: string, labName: string, orderNumber: string, hasAbnormalFlags: bool, firstSeenUtc: string}> $results
     * @param list<array{orderGuid: string, originalOrderNumber: string, status: string, statusUpdatedUtc: string}> $orders
     * @param list<array{labGuid: string, labName: string, compendiumAvailableUtc: string}> $compendiums
     */
    private function __construct(
        public readonly bool $available,
        public readonly array $results,
        public readonly array $orders,
        public readonly array $compendiums,
    ) {
    }

    public static function unavailable(): self
    {
        return new self(false, [], [], []);
    }

    public static function fromResponse(int $httpStatus, string $body): self
    {
        if ($httpStatus !== 200) {
            return self::unavailable();
        }
        $data = json_decode($body, true);
        if (!is_array($data) || ($data['isSuccess'] ?? true) === false) {
            return self::unavailable();
        }

        $results = [];
        foreach (self::rows($data['results'] ?? null) as $row) {
            $guid = WebhookGuid::normalize($row['resultGuid'] ?? null);
            if ($guid !== null) {
                $results[] = [
                    'resultGuid' => $guid,
                    'labGuid' => WebhookGuid::normalize($row['labGuid'] ?? null) ?? '',
                    'labName' => self::text($row['labName'] ?? null),
                    'orderNumber' => self::text($row['orderNumber'] ?? null),
                    'hasAbnormalFlags' => ($row['hasAbnormalFlags'] ?? false) === true,
                    'firstSeenUtc' => self::text($row['firstSeenUtc'] ?? null),
                ];
            }
        }
        $orders = [];
        foreach (self::rows($data['orders'] ?? null) as $row) {
            $orders[] = [
                'orderGuid' => WebhookGuid::normalize($row['orderGuid'] ?? null) ?? '',
                'originalOrderNumber' => self::text($row['originalOrderNumber'] ?? null),
                'status' => self::text($row['status'] ?? null),
                'statusUpdatedUtc' => self::text($row['statusUpdatedUtc'] ?? null),
            ];
        }
        $compendiums = [];
        foreach (self::rows($data['compendiums'] ?? null) as $row) {
            $guid = WebhookGuid::normalize($row['labGuid'] ?? null);
            if ($guid !== null) {
                $compendiums[] = [
                    'labGuid' => $guid,
                    'labName' => self::text($row['labName'] ?? null),
                    'compendiumAvailableUtc' => self::text($row['compendiumAvailableUtc'] ?? null),
                ];
            }
        }
        return new self(true, $results, $orders, $compendiums);
    }

    /** @return list<string> */
    public function resultGuids(): array
    {
        return array_column($this->results, 'resultGuid');
    }

    public function isResultReady(mixed $resultGuid): bool
    {
        $guid = WebhookGuid::normalize($resultGuid);
        return $guid !== null && in_array($guid, $this->resultGuids(), true);
    }

    /** @return array{results: int, abnormal: int, orders: int, compendiums: int} */
    public function counts(): array
    {
        return [
            'results' => count($this->results),
            'abnormal' => count(array_filter($this->results, fn(array $r): bool => $r['hasAbnormalFlags'])),
            'orders' => count($this->orders),
            'compendiums' => count($this->compendiums),
        ];
    }

    /**
     * The labs to show "New compendium available" for. When the Labs API answered, its list is the truth (it knows the last
     * install); otherwise the flags compendium pushes left in mod_dorn_settings stand in for it.
     *
     * @param array<string, string> $localFlags lab guid => when the push arrived (UTC)
     * @param array<string, string> $labNames lab guid => name, from mod_dorn_routes
     * @return list<array{labGuid: string, labName: string, availableUtc: string}>
     */
    public function newCompendiums(array $localFlags, array $labNames): array
    {
        if ($this->available) {
            return array_map(
                fn(array $c): array => ['labGuid' => $c['labGuid'], 'labName' => $c['labName'], 'availableUtc' => $c['compendiumAvailableUtc']],
                $this->compendiums
            );
        }
        $names = [];
        foreach ($labNames as $guid => $name) {
            $key = WebhookGuid::normalize((string) $guid);
            if ($key !== null) {
                $names[$key] = (string) $name;
            }
        }
        $flagged = [];
        foreach ($localFlags as $guid => $flaggedAt) {
            $key = WebhookGuid::normalize((string) $guid);
            if ($key !== null) {
                $flagged[] = ['labGuid' => $key, 'labName' => $names[$key] ?? '', 'availableUtc' => (string) $flaggedAt];
            }
        }
        return $flagged;
    }

    /** @return list<array<string, mixed>> */
    private static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
