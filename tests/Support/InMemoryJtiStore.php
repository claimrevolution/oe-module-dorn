<?php

/**
 * A JtiStore in memory, with DbJtiStore's 10-minute retention, for the token tests.
 */

declare(strict_types=1);

namespace OpenEMR\Modules\Dorn\Tests\Support;

use OpenEMR\Modules\Dorn\Webhook\DbJtiStore;
use OpenEMR\Modules\Dorn\Webhook\JtiStore;

final class InMemoryJtiStore implements JtiStore
{
    /** @var array<string, int> jti => when it was seen */
    public array $seen = [];

    public function remember(string $jti, int $now): bool
    {
        foreach ($this->seen as $known => $seenAt) {
            if ($seenAt < $now - DbJtiStore::RETENTION_SECONDS) {
                unset($this->seen[$known]);
            }
        }
        if (isset($this->seen[$jti])) {
            return false;
        }
        $this->seen[$jti] = $now;
        return true;
    }
}
