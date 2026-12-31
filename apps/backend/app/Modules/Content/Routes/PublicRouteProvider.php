<?php

namespace App\Modules\Content\Routes;

/**
 * A module's contribution to the public route manifest (Sprint 6 §3.2, ADR-046).
 *
 * paths(): every public detail path that currently renders published content, whether or not it
 * is indexable (a noindex campaign page is still a page). redirects(): canonical redirects the
 * module owns (for example a project presented by a case study).
 */
interface PublicRouteProvider
{
    /** @return list<string> */
    public function paths(): array;

    /** @return list<array{from:string, to:string, status:int}> */
    public function redirects(): array;
}
