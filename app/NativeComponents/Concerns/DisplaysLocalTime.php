<?php

namespace App\NativeComponents\Concerns;

use Carbon\Carbon;
use Native\Mobile\Facades\Device;

trait DisplaysLocalTime
{
    private ?string $deviceTimezone = null;

    protected function localTime(string $iso): Carbon
    {
        $this->deviceTimezone ??= Device::getTimezone() ?? 'UTC';

        return Carbon::parse($iso)->setTimezone($this->deviceTimezone);
    }
}
