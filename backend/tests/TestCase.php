<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Present the request as coming from the SPA.
     *
     * Sanctum's `EnsureFrontendRequestsAreStateful` only gives a request a
     * session when its `Origin`/`Referer` matches `sanctum.stateful`. Without
     * this header the tests would silently exercise the bearer-token path
     * instead of the cookie path the real SPA uses.
     */
    protected function fromSpa(): static
    {
        return $this->withHeader('Origin', (string) config('app.frontend_url'));
    }
}
